<?php

namespace App\Notifications;

use App\Models\Jornada;
use App\Models\Team;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reminds a team leader that a jornada's submission deadline is near. Sent
 * on-demand to the team's leader_email (leaders have no account). Not queued —
 * the app runs a DB queue on shared hosting; add ShouldQueue later if desired.
 */
class JornadaDeadlineReminder extends Notification
{
    public function __construct(
        private Team $team,
        private Jornada $jornada,
        private ?string $url,
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Recordatorio: cierre de ' . $this->jornada->name . ' — ' . $this->team->name)
            ->view('emails.league-deadline', [
                'team'     => $this->team,
                'jornada'  => $this->jornada,
                'url'      => $this->url,
                'deadline' => $this->jornada->submission_deadline,
            ]);
    }
}
