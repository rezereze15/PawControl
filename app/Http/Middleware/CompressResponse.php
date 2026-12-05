<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gzip text responses (pages and Inertia's JSON props) for clients that accept it.
 *
 * Dashboard props are repetitive JSON, so they shrink to a fraction of their size. That
 * matters on the leg from this server to the Cloudflare tunnel, which carries responses
 * uncompressed otherwise. Anything already encoded, streamed, binary or tiny is left alone.
 */
class CompressResponse
{
    /** Below this, gzip's overhead isn't worth it. */
    private const MIN_BYTES = 1024;

    /** Fast, with most of the size win (levels above this cost much more CPU for little gain). */
    private const LEVEL = 5;

    private const TYPES = ['text/html', 'application/json', 'text/plain', 'text/css', 'application/javascript', 'image/svg+xml'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->shouldCompress($request, $response)) {
            return $response;
        }

        $compressed = gzencode((string) $response->getContent(), self::LEVEL);
        if ($compressed === false) {
            return $response;
        }

        $response->setContent($compressed);
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Content-Length', (string) strlen($compressed));
        $response->setVary(array_unique([...$response->getVary(), 'Accept-Encoding']));

        return $response;
    }

    private function shouldCompress(Request $request, Response $response): bool
    {
        if (! function_exists('gzencode') || $request->isMethod('HEAD')) {
            return false;
        }

        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return false;
        }

        if ($response->headers->has('Content-Encoding') || ! $this->acceptsGzip((string) $request->header('Accept-Encoding'))) {
            return false;
        }

        if ($response->getStatusCode() < 200 || in_array($response->getStatusCode(), [204, 304], true)) {
            return false;
        }

        $type = strtolower(strtok((string) $response->headers->get('Content-Type'), ';') ?: '');
        $content = $response->getContent();

        return in_array(trim($type), self::TYPES, true) && is_string($content) && strlen($content) >= self::MIN_BYTES;
    }

    /** "gzip" listed, and not turned off with q=0. */
    private function acceptsGzip(string $header): bool
    {
        foreach (explode(',', strtolower($header)) as $part) {
            $pieces = array_map('trim', explode(';', $part));

            if ($pieces[0] !== 'gzip') {
                continue;
            }

            foreach (array_slice($pieces, 1) as $param) {
                if (preg_match('/^q=0(\.0+)?$/', $param)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }
}
