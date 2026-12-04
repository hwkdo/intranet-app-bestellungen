<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Notifications;

use Hwkdo\IntranetAppBase\Notifications\IntranetNotification;
use Hwkdo\IntranetAppBestellungen\IntranetAppBestellungen;
use Hwkdo\IntranetAppBestellungen\Models\Bestellung;
use Illuminate\Notifications\Messages\MailMessage;
use NotificationChannels\WebPush\WebPushMessage;

class BestellungAbgelehntNotification extends IntranetNotification
{
    public function __construct(
        public readonly Bestellung $bestellung,
        public readonly string $grund,
        public readonly ?string $abgelehntVon = null,
    ) {
        parent::__construct();
    }

    public function typeKey(): string
    {
        return 'bestellungen.order_rejected';
    }

    public function ablehnungstext(): string
    {
        $von = trim((string) $this->abgelehntVon);

        if ($von === '') {
            return 'Ihre Bestellung '.$this->bestellung->nummer.' wurde abgelehnt.';
        }

        return 'Ihre Bestellung '.$this->bestellung->nummer.' wurde von '.$von.' abgelehnt.';
    }

    public function kurztext(): string
    {
        $von = trim((string) $this->abgelehntVon);
        $wer = $von !== '' ? ' von '.$von : '';

        return $this->bestellung->nummer.' wurde'.$wer.' abgelehnt: '.$this->grund;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Bestellung abgelehnt: '.$this->bestellung->nummer)
            ->line($this->ablehnungstext())
            ->line('Grund: '.$this->grund)
            ->action('Bestellung öffnen', route('apps.bestellungen.detail', $this->bestellung));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->inboxPayload(
            title: 'Bestellung abgelehnt',
            body: $this->kurztext(),
            url: route('apps.bestellungen.detail', $this->bestellung),
            appIdentifier: IntranetAppBestellungen::identifier(),
        );
    }

    public function toWebPush(object $notifiable, mixed $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title('Bestellung abgelehnt')
            ->body($this->kurztext())
            ->data(['url' => route('apps.bestellungen.detail', $this->bestellung)]);
    }

    public function toTeams(object $notifiable): array
    {
        return [
            'preview' => $this->kurztext(),
            'topic' => 'Bestellungen',
            'url' => route('apps.bestellungen.detail', $this->bestellung),
        ];
    }
}
