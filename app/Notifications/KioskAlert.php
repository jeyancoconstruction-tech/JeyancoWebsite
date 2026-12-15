<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class KioskAlert extends Notification
{
    private static array $meta = [
        'kiosk_offline' => [
            'icon'  => 'fa-plug-circle-xmark',
            'color' => '#dc2626',
            'link'  => '/dashboard',
        ],
        'kiosk_online' => [
            'icon'  => 'fa-plug-circle-check',
            'color' => '#16a34a',
            'link'  => '/dashboard',
        ],
        'kiosk_geofence' => [
            'icon'  => 'fa-location-crosshairs',
            'color' => '#dc2626',
            'link'  => '/dashboard',
        ],
        // System Settings → Kiosks → Unknown fingerprints.
        'kiosk_unknown' => [
            'icon'  => 'fa-fingerprint',
            'color' => '#d97706',
            'link'  => '/employees/register',
        ],
        // A worker posted a complaint at the kiosk.
        'kiosk_complaint' => [
            'icon'  => 'fa-comment-dots',
            'color' => '#d97706',
            'link'  => '/complaints',
        ],
        // A worker asked for overtime at the kiosk.
        'kiosk_overtime' => [
            'icon'  => 'fa-business-time',
            'color' => '#2563eb',
            'link'  => '/overtime?tab=requests',
        ],
        'kiosk_geofence_ok' => [
            'icon'  => 'fa-location-dot',
            'color' => '#16a34a',
            'link'  => '/dashboard',
        ],
    ];

    public function __construct(
        private string $subtype,
        private string $title,
        private string $message,
        private string $uniqueKey,
    ) {}

    public function via(): array
    {
        return ['database'];
    }

    public function toDatabase(): array
    {
        $m = self::$meta[$this->subtype] ?? self::$meta['kiosk_offline'];

        return [
            'key'     => $this->uniqueKey,
            'subtype' => $this->subtype,
            'title'   => $this->title,
            'message' => $this->message,
            'link'    => $m['link'],
            'icon'    => $m['icon'],
            'color'   => $m['color'],
        ];
    }

    /**
     * Fire a kiosk state-transition alert. Callers already de-duplicate by
     * comparing against the last known state, so every call here is a genuine
     * transition and gets its own fresh notification.
     */
    public static function fire($user, string $subtype, string $title, string $message): void
    {
        $key = $subtype . '_' . now()->timestamp . '_' . Str::random(6);

        $user->notify(new self($subtype, $title, $message, $key));
    }

    /** An alert that is sent once for its key, however often its cause repeats. */
    public static function fireOnce($user, string $subtype, string $key, string $title, string $message): void
    {
        $exists = $user->notifications()
            ->where('type', self::class)
            ->where('data->key', $key)
            ->exists();

        if (! $exists) {
            $user->notify(new self($subtype, $title, $message, $key));
        }
    }
}
