// Small helpers for the owner's Home. The server sends clinic dates ("2026-12-06") and
// clinic clock times ("2026-12-06T09:52:00"), so they are read as text here and never
// moved to the browser's timezone.

const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];

/** How many names the server gives as examples (OwnerHome::EXAMPLES). */
export const EXAMPLES = 3;

const parts = (date) => date.split("-").map(Number);

/** "Dec 6" */
export function shortDate(date) {
    const [, month, day] = parts(date);
    return `${MONTHS[month - 1]} ${day}`;
}

/** "Sunday, December 6, 2026" */
export function longDate(date) {
    const [year, month, day] = parts(date);
    return new Date(Date.UTC(year, month - 1, day))
        .toLocaleDateString("en-US", { weekday: "long", month: "long", day: "numeric", year: "numeric", timeZone: "UTC" });
}

/** The date `days` later (earlier when negative): shiftDate("2026-12-01", -1) is "2026-11-30". */
export function shiftDate(date, days) {
    const [year, month, day] = parts(date);
    return new Date(Date.UTC(year, month - 1, day + days)).toISOString().slice(0, 10);
}

/** "Today, 9:52 AM", "Yesterday, 3:10 PM" or "Dec 3, 3:10 PM", from a clinic clock time. */
export function whenPaid(dateTime, today) {
    const date = dateTime.slice(0, 10);
    const [hours, minutes] = dateTime.slice(11, 16).split(":").map(Number);
    const time = `${hours % 12 || 12}:${String(minutes).padStart(2, "0")} ${hours < 12 ? "AM" : "PM"}`;
    const day = date === today ? "Today" : date === shiftDate(today, -1) ? "Yesterday" : shortDate(date);
    return `${day}, ${time}`;
}

/** "Good morning" / "Good afternoon" / "Good evening", from the clinic time "9:41 AM". */
export function greeting(clockTime) {
    const [, hour, half] = String(clockTime).match(/^(\d{1,2}):\d{2} (AM|PM)$/) ?? [];
    if (!hour) return "Hello";
    const hour24 = (Number(hour) % 12) + (half === "PM" ? 12 : 0);
    if (hour24 < 12) return "Good morning";
    return hour24 < 18 ? "Good afternoon" : "Good evening";
}

/** "1 bill", "3 bills"; give the plural when it isn't the word + "s" ("supplies"). */
export function plural(count, word, many = `${word}s`) {
    return `${count.toLocaleString()} ${count === 1 ? word : many}`;
}

/** "Coco", "Coco and Max", "Coco, Max and Bella"; "Coco, Max, Bella and others" when the list was cut short. */
export function joinNames(names, cutShort = false) {
    if (cutShort) return `${names.join(", ")} and others`;
    if (names.length <= 1) return names[0] ?? "";
    return `${names.slice(0, -1).join(", ")} and ${names.at(-1)}`;
}
