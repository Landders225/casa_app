<?php

namespace App\Notifications;

use App\Domain\Entretien\SitesEntretien;
use App\Notifications\Concerns\EnvoiMailResilient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Modification d'un entretien déjà planifié (Lot 15b) — envoyée quand
 * l'évaluateur change au moins une des 3 valeurs date/heure/lieu d'un
 * entretien qui existait déjà (`EntretienController::update`). Classe
 * DÉDIÉE, distincte d'`EntretienPlanifie` — même patron que les 4 mails de
 * l'ADR-33 (1 classe par événement métier), plus simple à tester isolément.
 *
 * Ne se déclenche PAS à la première planification (déjà couverte par
 * `EntretienPlanifie`), ni sur une mise à jour de présence/observation/notes
 * qui ne touche pas date/heure/lieu.
 *
 * Contenu : uniquement date/heure/lieu — jamais de score, de barème ou de nom
 * d'évaluateur (même garde-fou que les 4 mails de l'ADR-33 et le résidu de
 * risque documenté pour l'entretien : structurellement, seul un candidat
 * éligible et affecté peut recevoir ce mail).
 *
 * Lot entretien-html — `toMail()` devient MULTIPART, même traitement que
 * `EntretienPlanifie` (bloc lieu/consignes PARTAGÉ via le partiel
 * `emails.entretien-lieu-consignes`) : vue HTML qui ÉNONCE EXPLICITEMENT
 * qu'il s'agit d'une MODIFICATION d'une convocation déjà envoyée (jamais une
 * nouvelle convocation), et vue TEXTE `emails.entretien-replanifie` (même
 * fichier qu'avant ce lot, ENRICHI du nom+adresse du site, des consignes et
 * du téléphone CCI-CI — date/heure/lieu bruts conservés).
 */
class EntretienReplanifie extends Notification implements ShouldQueue
{
    use EnvoiMailResilient;
    use Queueable;

    public function __construct(
        private readonly string $date,
        private readonly string $heure,
        private readonly string $lieu,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->canauxInformatifs();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $appName = config('app.name');
        $dateLongue = $this->dateLongue();
        $heureFormatee = $this->heureFormatee();

        // Voir le commentaire d'`EntretienPlanifie::toMail()` : un seul
        // tableau, identique pour les deux vues (`->text()` écrase `viewData`,
        // ne fusionne pas).
        $donnees = [
            'appName' => $appName,
            'dateLongue' => $dateLongue,
            'heureFormatee' => $heureFormatee,
            'site' => SitesEntretien::pour($this->lieu),
            'lienMaps' => SitesEntretien::lienMaps($this->lieu),
            'date' => $this->date,
            'heure' => $this->heure,
            'lieu' => $this->lieu,
            'lien' => rtrim((string) config('app.url'), '/').'/candidat',
        ];

        return (new MailMessage)
            ->subject("Modification de votre convocation {$appName} : {$dateLongue} à {$heureFormatee}")
            ->view('emails.entretien-replanifie-html', $donnees)
            ->text('emails.entretien-replanifie', $donnees);
    }

    /** @see EntretienPlanifie::dateLongue() — même logique, dupliquée volontairement (pas de pont entre les deux classes). */
    private function dateLongue(): string
    {
        return Carbon::createFromFormat('d/m/Y', $this->date, 'Africa/Abidjan')
            ->locale('fr')
            ->isoFormat('dddd D MMMM YYYY');
    }

    /** @see EntretienPlanifie::heureFormatee() */
    private function heureFormatee(): string
    {
        return str_replace(':', 'h', substr($this->heure, 0, 5));
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'categorie' => 'entretien',
            'titre' => 'Modification de votre entretien',
            'message' => "Nouvelle date : le {$this->date} à {$this->heure}, {$this->lieu}.",
            'lien' => '/candidat',
        ];
    }
}
