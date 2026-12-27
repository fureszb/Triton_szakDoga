<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A munkatárs által felvett ügyfél ezen a linken állítja be a saját jelszavát. */
class FiokLetrehozvaNotification extends Notification
{
    public function __construct(private string $token)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);
        $perc = config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject('Ügyfélfiókja elkészült – TRITON SECURITY')
            ->greeting('Tisztelt '.$notifiable->nev.'!')
            ->line('Létrehoztuk az ügyfélfiókját. A belépéshez kérjük, állítsa be a jelszavát.')
            ->action('Jelszó beállítása', $url)
            ->line("A link {$perc} percig érvényes. Ha lejárt, a bejelentkező oldalon az „Elfelejtett jelszó” gombbal kérhet újat.")
            ->salutation('Üdvözlettel: TRITON SECURITY');
    }
}
