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
 * Convocation à l'entretien (Lot 12b, ADR-33) — envoyée UNE SEULE FOIS, à la
 * première planification (première saisie de date/heure/lieu par l'évaluateur,
 * `EntretienController::update`). Une replanification ultérieure ne redéclenche
 * JAMAIS cette classe-ci — elle déclenche `EntretienReplanifie` (Lot 15b), une
 * classe dédiée, si au moins une des 3 valeurs a réellement changé.
 *
 * Résidu documenté (ADR-33, Étape 1 point d) : seuls les candidats éligibles et
 * affectés peuvent structurellement recevoir ce mail (le dossier doit être
 * verrouillé, ce qui exige une affectation, jamais possible pour un dossier
 * `non_eligible`). Accepté comme trace d'un acte physique réel (l'entretien
 * existerait de toute façon, avec ou sans cet e-mail) — de nature différente
 * des mails soumission/publication, purs artefacts numériques.
 *
 * Contenu : uniquement date/heure/lieu — jamais de score, de barème ou de nom
 * d'évaluateur.
 *
 * Lot 12c (ADR-33, extension) — canal `database` en plus de `mail` : même
 * date/heure/lieu, jamais de score ni de nom d'évaluateur dans `toDatabase()`
 * (INCHANGÉ par le lot ci-dessous — volet e-mail uniquement).
 *
 * Lot entretien-html — `toMail()` devient MULTIPART : vue HTML enrichie (nom
 * de site complet + adresse + lien Maps via `SitesEntretien`, consignes
 * pièce d'identité/15 min/téléphone CCI-CI) + vue TEXTE `emails.entretien-planifie`
 * (même fichier qu'avant ce lot, ENRICHI — date/heure/lieu bruts conservés,
 * complétés par le nom+adresse du site, les consignes et le téléphone
 * CCI-CI, pour rester une alternative texte complète, pas seulement
 * minimale) — aucun client mail n'affiche jamais les deux parties à la
 * fois, donc ce fichier reste la seule vue vraiment lue sur un client qui
 * ne rend pas le HTML.
 */
class EntretienPlanifie extends Notification implements ShouldQueue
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

        // UN SEUL tableau de données, passé IDENTIQUE aux deux vues : le 2e
        // argument de `->text()` REMPLACE `viewData` (`MailMessage::text()`
        // délègue à `view()`, qui écrase, ne fusionne pas) — un tableau
        // différent par vue ferait perdre les clés HTML-only à l'envoi réel.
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
            ->subject("Convocation à votre entretien {$appName} : {$dateLongue} à {$heureFormatee}")
            ->view('emails.entretien-planifie-html', $donnees)
            ->text('emails.entretien-planifie', $donnees);
    }

    /**
     * Date en toutes lettres, en français, fuseau Africa/Abidjan — `$this->date`
     * arrive déjà formatée `d/m/Y` par `EntretienController::update` (round-trip
     * DB -> Carbon -> chaîne), donc re-parsée ici plutôt que de changer la
     * signature du constructeur (inchangée, point d'appel inchangé).
     */
    private function dateLongue(): string
    {
        return Carbon::createFromFormat('d/m/Y', $this->date, 'Africa/Abidjan')
            ->locale('fr')
            ->isoFormat('dddd D MMMM YYYY');
    }

    /**
     * `entretien.heure` (colonne Postgres `time`, saisie en heure locale
     * Abidjan par l'évaluateur, aucun fuseau à convertir) -> « 08h30 ».
     */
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
            'titre' => 'Convocation à un entretien',
            'message' => "Le {$this->date} à {$this->heure}, {$this->lieu}.",
            'lien' => '/candidat',
        ];
    }
}
