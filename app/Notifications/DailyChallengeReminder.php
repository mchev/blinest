<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class DailyChallengeReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $streak) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $unsubscribeUrl = URL::signedRoute('challenges.daily.reminder.unsubscribe', ['user' => $notifiable->id]);

        $message = (new MailMessage)
            ->subject(__('messages.daily_reminder_subject'))
            ->greeting(__('messages.daily_reminder_title', ['name' => $notifiable->name]))
            ->line(__('messages.daily_reminder_intro'));

        if ($this->streak > 0) {
            $message->line(__('messages.daily_reminder_streak', ['count' => $this->streak]));
        }

        return $message
            ->action(__('messages.daily_reminder_action'), route('challenges.daily'))
            ->line(__('messages.daily_reminder_unsubscribe', ['url' => $unsubscribeUrl]))
            ->salutation(__('messages.salutations'));
    }
}
