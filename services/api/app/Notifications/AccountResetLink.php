<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;

class AccountResetLink extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] private string $token) {}

    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        return ! $notifiable->trashed() && $notifiable->active && Password::tokenExists($notifiable, $this->token);
    }

    public function toMail(User $notifiable): MailMessage
    {
        $fragment = http_build_query(['token' => $this->token, 'email' => $notifiable->email], encoding_type: PHP_QUERY_RFC3986);
        $link = rtrim(config('app.url'), '/').'/reset-password#'.$fragment;

        return (new MailMessage)
            ->mailer('smtp')
            ->subject('Tautan pengaturan password NuzulEdu')
            ->greeting('Halo '.$notifiable->name.',')
            ->line('Gunakan tautan ini untuk mengatur password akun NuzulEdu Anda.')
            ->action('Atur password', $link)
            ->line('Tautan berlaku selama 30 menit.')
            ->line('Abaikan email ini jika Anda tidak mengharapkannya.');
    }
}
