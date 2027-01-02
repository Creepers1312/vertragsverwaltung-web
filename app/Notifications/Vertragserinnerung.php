<?php

namespace App\Notifications;

use App\Support\Mailtext;
use App\Support\Mailversand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Verschlüsselt in der Warteschlange, weil dort keine Zeilenregeln für private Verträge gelten */
class Vertragserinnerung extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public array $backoff = [60, 600, 3600, 10800, 21600];

    /** @param list<array{id: int, name: string, titel: string, folge: string}> $vertraege */
    public function __construct(private string $anrede, private array $vertraege) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $einer = count($this->vertraege) === 1;
        $erster = $this->vertraege[0];
        $mail = Mailversand::nachricht()
            ->subject($einer ? Mailtext::sicher($erster['name']).': '.$erster['titel'] : __(':anzahl Verträge brauchen deine Aufmerksamkeit', ['anzahl' => count($this->vertraege)]))
            ->greeting(__('Hallo :name!', ['name' => Mailtext::sicher($this->anrede)]));

        foreach ($this->vertraege as $v) {
            $mail->line('**'.Mailtext::sicher($v['name'])."**: {$v['titel']}")->line($v['folge']);
        }

        return $mail
            ->action($einer ? __('Vertrag öffnen') : __('Übersicht öffnen'), $einer ? route('vertrag', $erster['id']) : route('uebersicht'))
            ->line(__('Wann du erinnert wirst, stellst du in der Anwendung unter Einstellungen → Benachrichtigungen ein.'))
            ->salutation(config('app.name'));
    }
}
