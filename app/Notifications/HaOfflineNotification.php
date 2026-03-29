<?php

namespace App\Notifications;

use App\Models\Megrendeles;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class HaOfflineNotification extends Notification
{
    use Queueable;

    public function __construct(
        private Megrendeles $megrendeles,
        private string $entityId,
        private string $state
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('[TRITON] HA offline riasztás – ' . $this->megrendeles->megrendeles_nev)
            ->greeting('Figyelem!')
            ->line("Az ügyfél Home Assistant rendszere offline állapotot jelzett.")
            ->line("**Megrendelés:** {$this->megrendeles->megrendeles_nev} (#{$this->megrendeles->id})")
            ->line("**Ügyfél:** " . ($this->megrendeles->ugyfel?->nev ?? '—'))
            ->line("**Entitás:** {$this->entityId}")
            ->line("**Állapot:** {$this->state}")
            ->action('Megrendelés megtekintése', route('megrendeles.show', $this->megrendeles->id))
            ->line('Ez egy automatikus értesítés a TRITON rendszertől.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'tipus'          => 'ha_offline',
            'megrendeles_id' => $this->megrendeles->id,
            'megrendeles_nev'=> $this->megrendeles->megrendeles_nev,
            'entity_id'      => $this->entityId,
            'state'          => $this->state,
            'ugyfel_nev'     => $this->megrendeles->ugyfel?->nev,
            'url'            => route('megrendeles.show', $this->megrendeles->id),
        ];
    }
}
