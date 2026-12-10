<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * One line in the bell on the web and in the phone's notification shade.
 * Stored only in the database; the Android app collects it when it checks in.
 */
class AppNotice extends Notification
{
    /**
     * @param  string  $target  the app screen to open: approvals, requests, assets, payslips, attendance, team
     */
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $target,
        public readonly ?string $url = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{title:string, body:string, target:string, url:?string}
     */
    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'target' => $this->target, 'url' => $this->url];
    }
}
