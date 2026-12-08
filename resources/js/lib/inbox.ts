const DAY = 86_400_000;

export function initials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);

    if (parts.length === 0) {
        return '?';
    }

    const first = parts[0]?.[0] ?? '';
    const last = parts.length > 1 ? (parts[parts.length - 1]?.[0] ?? '') : '';

    return (first + last).toUpperCase();
}

export function fullDate(value: string | null): string {
    return value === null
        ? 'Date unknown'
        : new Date(value).toLocaleString(undefined, {
              dateStyle: 'medium',
              timeStyle: 'short',
          });
}

export function shortDate(value: string | null): string {
    if (value === null) {
        return 'Date unknown';
    }

    const days = Math.floor((Date.now() - new Date(value).getTime()) / DAY);

    if (days <= 0) {
        return 'Today';
    }

    if (days === 1) {
        return 'Yesterday';
    }

    if (days < 7) {
        return `${days} days ago`;
    }

    return new Date(value).toLocaleDateString(undefined, {
        dateStyle: 'medium',
    });
}

// Days left to answer, from the review date and the site's reply window.
// Only a hint: the server decides whether a reply is still allowed.
export function daysLeft(
    reviewedAt: string | null,
    windowDays: number | null,
): number | null {
    if (reviewedAt === null || windowDays === null) {
        return null;
    }

    const closes = new Date(reviewedAt).getTime() + windowDays * DAY;

    return Math.ceil((closes - Date.now()) / DAY);
}
