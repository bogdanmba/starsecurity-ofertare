<?php

namespace App\Notifications;

use App\Models\RadarLicitatie;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LicitatiiNoiRadar extends Notification
{
    /** @param list<RadarLicitatie> $licitatii */
    public function __construct(public array $licitatii) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $n = count($this->licitatii);
        $m = (new MailMessage)
            ->subject($n === 1 ? 'Radar: o licitație nouă' : "Radar: $n licitații noi")
            ->greeting('Licitații noi pe licitatiipublice.ro')
            ->line($n === 1 ? 'Verificarea de azi a găsit o licitație nouă în domeniile urmărite:' : "Verificarea de azi a găsit $n licitații noi în domeniile urmărite:");
        foreach (array_slice($this->licitatii, 0, 30) as $l) {
            $termen = $l->termen_limita?->copy()->timezone('Europe/Bucharest')->format($l->termen_are_ora ? 'd.m.Y H:i' : 'd.m.Y') ?? '—';
            $valoare = $l->valoare_estimata !== null ? number_format((float) $l->valoare_estimata, 0, ',', '.').' '.($l->moneda ?? 'RON') : 'valoare nepublicată';
            $m->line("• {$l->titlu} – {$l->localizare}, termen $termen, $valoare");
        }
        if ($n > 30) {
            $m->line('… și încă '.($n - 30).'.');
        }

        return $m->action('Deschide Radarul', route('radar.index'));
    }
}
