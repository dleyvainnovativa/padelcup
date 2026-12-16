<?php

namespace App\Console\Commands;

use App\Models\Jornada;
use App\Notifications\JornadaDeadlineReminder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Emails team leaders when an OPEN jornada's submission deadline is approaching,
 * once per jornada. Schedule hourly.
 *
 *   php artisan league:remind-deadlines
 *
 * Schedule (routes/console.php or bootstrap/app.php):
 *   Schedule::command('league:remind-deadlines')->hourly();
 */
class RemindJornadaDeadlines extends Command
{
    protected $signature = 'league:remind-deadlines {--hours=24 : Remind when the deadline is within this many hours}';

    protected $description = 'Remind team leaders of approaching jornada submission deadlines';

    public function handle(): int
    {
        $within = now()->addHours((int) $this->option('hours'));

        $jornadas = Jornada::query()
            ->where('status', Jornada::ABIERTA)
            ->whereNotNull('submission_deadline')
            ->whereNull('deadline_reminded_at')
            ->where('submission_deadline', '>', now())
            ->where('submission_deadline', '<=', $within)
            ->with('league.teams')
            ->get();

        if ($jornadas->isEmpty()) {
            $this->info('No hay jornadas por recordar.');
            return self::SUCCESS;
        }

        $sent = 0;
        foreach ($jornadas as $jornada) {
            foreach ($jornada->league->teams as $team) {
                if (! $team->is_active || blank($team->leader_email)) continue;

                try {
                    Notification::route('mail', $team->leader_email)
                        ->notify(new JornadaDeadlineReminder($team, $jornada, $team->leaderUrl()));
                    $sent++;
                } catch (\Throwable $e) {
                    $this->warn("No se pudo enviar a {$team->leader_email}: {$e->getMessage()}");
                }
            }
            // Mark once so we don't re-send, even if some teams had no email.
            $jornada->update(['deadline_reminded_at' => now()]);
        }

        $this->info("Recordatorios enviados: {$sent} (jornadas: {$jornadas->count()}).");
        return self::SUCCESS;
    }
}
