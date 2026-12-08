<?php

namespace App\Console\Commands;

use App\Models\Pet;
use App\Models\User;
use App\Services\SupabaseStorage;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Shrinks pet and profile photos that were uploaded before the browser started
 * resizing them: each is scaled to fit 600px and re-encoded as WebP.
 *
 * Without --apply it only reports what it would save. With --apply it uploads the
 * small copy as a new object, points the database row at it, and keeps the original
 * in the bucket unless --delete-originals is given. Every change is written to
 * storage/app/photo-shrink-*.json so it can be undone.
 *
 * Needs the GD extension. If php.ini does not load it:
 *   php -d extension=gd -d extension=exif artisan photos:shrink
 */
class ShrinkStoredPhotos extends Command
{
    protected $signature = 'photos:shrink
        {--apply : Upload the shrunk photos and update the database}
        {--delete-originals : With --apply, delete the original objects afterwards}
        {--max=600 : Longest side in pixels}
        {--quality=80 : WebP quality (0-100)}';

    protected $description = 'Resize stored pet and profile photos to small WebP files';

    private const SKIP_BELOW_BYTES = 100 * 1024;

    /** @var list<array{type: string, id: int|string, bucket: string, old: string, new: string, old_bytes: int, new_bytes: int}> */
    private array $changes = [];

    public function handle(SupabaseStorage $storage): int
    {
        if (! function_exists('imagewebp')) {
            $this->error('PHP has no GD/WebP support. Run: php -d extension=gd -d extension=exif artisan photos:shrink');

            return self::FAILURE;
        }

        if (! $storage->isConfigured()) {
            $this->error('Supabase storage is not configured.');

            return self::FAILURE;
        }

        // A decoded 4000px phone photo needs ~50 MB; the default 128 MB is too tight.
        ini_set('memory_limit', '1G');

        $apply = (bool) $this->option('apply');
        $this->info($apply ? 'Shrinking photos…' : 'Preview only (nothing is changed). Add --apply to shrink.');

        $before = $after = $done = $skipped = $failed = 0;

        $targets = [];
        foreach (Pet::query()->whereNotNull('photo_path')->where('photo_disk', SupabaseStorage::DISK)->get() as $pet) {
            $targets[] = ['pet', $pet, 'photo_path', SupabaseStorage::petPhotosBucket()];
        }
        foreach (User::query()->whereNotNull('profile_photo_path')->get() as $user) {
            $targets[] = ['user', $user, 'profile_photo_path', SupabaseStorage::profilePhotosBucket()];
        }

        foreach ($targets as [$type, $model, $column, $bucket]) {
            $path = $model->{$column};
            $label = "{$type} #{$model->getKey()}";

            try {
                $original = Http::timeout(30)->get($storage->signedUrl($bucket, $path, 120))->throw()->body();
                $small = $this->shrink($original);
                gc_collect_cycles();

                if (strlen($original) < self::SKIP_BELOW_BYTES || $small === null || strlen($small) >= strlen($original)) {
                    $skipped++;
                    $this->line("  skip  {$label}  ".$this->kb(strlen($original)).' (already small)');

                    continue;
                }

                $before += strlen($original);
                $after += strlen($small);
                $this->line("  {$label}  ".$this->kb(strlen($original)).' → '.$this->kb(strlen($small)));

                if ($apply) {
                    $newPath = $this->replace($storage, $model, $column, $bucket, $path, $small);
                    $this->changes[] = [
                        'type' => $type, 'id' => $model->getKey(), 'bucket' => $bucket,
                        'old' => $path, 'new' => $newPath,
                        'old_bytes' => strlen($original), 'new_bytes' => strlen($small),
                    ];
                }

                $done++;
            } catch (Throwable $exception) {
                $failed++;
                $this->warn("  fail  {$label}: {$exception->getMessage()}");
            }
        }

        if ($this->changes !== []) {
            $log = 'photo-shrink-'.now()->format('Ymd-His').'.json';
            Storage::disk('local')->put($log, json_encode($this->changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->info('Changes saved to '.Storage::disk('local')->path($log).' (old and new path of each photo).');

            if ($this->option('delete-originals')) {
                foreach ($this->changes as $change) {
                    rescue(fn () => $storage->delete($change['bucket'], $change['old']), report: false);
                }
                $this->info('Originals deleted.');
            } else {
                $this->info('Originals were kept in Supabase as a backup.');
            }
        }

        $this->newLine();
        $this->info(sprintf(
            '%s %d photo(s): %s → %s. Skipped %d, failed %d.',
            $apply ? 'Shrunk' : 'Would shrink',
            $done, $this->kb($before), $this->kb($after), $skipped, $failed,
        ));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** Returns WebP bytes scaled to fit --max, or null if the data is not a readable image. */
    private function shrink(string $bytes): ?string
    {
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }

        $image = $this->applyExifRotation($image, $bytes);

        $max = max(1, (int) $this->option('max'));
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $max / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $resized = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        unset($image);

        ob_start();
        imagewebp($resized, null, (int) $this->option('quality'));

        return ob_get_clean() ?: null;
    }

    /** Phone JPEGs store rotation in EXIF; bake it in so photos stay upright. */
    private function applyExifRotation(\GdImage $image, string $bytes): \GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($bytes, "\xFF\xD8")) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    /** Upload the small copy beside the original and point the row at it. */
    private function replace(SupabaseStorage $storage, $model, string $column, string $bucket, string $oldPath, string $small): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'shrink');
        file_put_contents($tmp, $small);

        try {
            $prefix = trim(dirname($oldPath), './') ?: (string) $model->getKey();
            $newPath = $storage->upload(new UploadedFile($tmp, 'photo.webp', 'image/webp', null, true), $bucket, $prefix);
        } finally {
            @unlink($tmp);
        }

        // toBase() skips Eloquent, so updated_at is left alone.
        $updated = $model::query()->whereKey($model->getKey())->where($column, $oldPath)->toBase()->update([$column => $newPath]);

        if ($updated !== 1) {
            rescue(fn () => $storage->delete($bucket, $newPath), report: false);
            throw new RuntimeException('Row changed while shrinking; left as it was.');
        }

        return $newPath;
    }

    private function kb(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : round($bytes / 1024).' KB';
    }
}
