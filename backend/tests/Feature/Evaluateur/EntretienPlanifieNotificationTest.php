<?php

namespace Tests\Feature\Evaluateur;

use App\Domain\Entretien\SitesEntretien;
use App\Models\Candidature;
use App\Models\User;
use App\Notifications\EntretienPlanifie;
use App\Notifications\EntretienReplanifie;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * Lot 12b (ADR-33) — mail de convocation à l'entretien.
 *
 * Envoyé UNE SEULE FOIS, à la première planification (première saisie de
 * date/heure/lieu). Contenu : uniquement date/heure/lieu, jamais de score ou
 * de barème (résidu de risque documenté en ADR-33 point d : structurellement,
 * seuls des candidats éligibles et affectés peuvent recevoir ce mail).
 *
 * Une replanification ultérieure ne redéclenche JAMAIS cette classe — elle
 * déclenche `EntretienReplanifie` (Lot 15b), couverte en détail (contenu,
 * indiscernabilité, canaux) par `EntretienReplanifieNotificationTest`.
 *
 * Lot entretien-html — `toMail()` est devenu MULTIPART (HTML enrichi +
 * texte brut). Modifications apportées à CE fichier, chacune justifiée :
 *  - `test_mail_envoye_a_la_premiere_planification` : le corps RENDU
 *    (`render()`) est désormais le HTML (cf. `Mailer::render()`, qui préfère
 *    la partie HTML si elle existe) — « Le Plateau » n'y apparaît plus
 *    littéralement (remplacé par le nom+adresse du site réel), la date n'est
 *    plus `06/07/2026` mais en toutes lettres : les anciennes assertions sur
 *    ces deux points sont donc remplacées par les nouvelles valeurs
 *    attendues, PAS supprimées sans équivalent. Les 5 mots interdits
 *    (score/barème/…) restent vérifiés à l'identique.
 *  - Nouveau test `test_vue_texte_brut_garde_date_heure_lieu_bruts_et_lisibles`
 *    : couvre la partie TEXTE de l'e-mail (jamais exercée par `render()`,
 *    qui ne rend que le HTML) — c'est elle qui porte la garantie « au moins
 *    date/heure/lieu lisibles » demandée pour le texte brut.
 *  - Nouveau test `test_sujet_contient_la_date_en_toutes_lettres_et_l_heure`.
 *  - Nouveau test `test_lien_maps_present_pour_le_lieu_de_l_entretien`.
 *  - Nouveau test `test_aucune_donnee_evaluateur_dans_le_mail_html_ou_texte`
 *    : seule nouveauté de couverture de ce lot — jusqu'ici, aucun test ne
 *    vérifiait l'ABSENCE du prénom/nom/e-mail RÉELS de l'évaluateur affecté
 *    (les 5 mots déjà testés sont des termes de scoring génériques, pas une
 *    identité).
 */
class EntretienPlanifieNotificationTest extends TestCase
{
    use CreeContexteEvaluation;
    use RefreshDatabase;

    private User $evaluateur;

    private User $candidatUser;

    private Candidature $candidature;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
        $this->seedReferentiels();
        $this->seedBareme();
        $this->evaluateur = $this->creerEvaluateur('eval-entretien@casa-demo.ci');
        $this->candidatUser = $this->creerCandidat('cand-entretien@casa-demo.ci');
        $this->candidature = $this->verrouillerDossier(
            $this->candidatureAffectee($this->candidatUser, $this->evaluateur),
        );
    }

    private function url(string $suffixe = ''): string
    {
        return "/api/evaluateur/candidatures/{$this->candidature->id}/entretien{$suffixe}";
    }

    public function test_mail_envoye_a_la_premiere_planification(): void
    {
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'date' => '2026-07-06', 'heure' => '09:00', 'lieu' => 'Le Plateau',
        ])->assertOk();

        Notification::assertSentTo($this->candidatUser, EntretienPlanifie::class, function ($n) {
            // `render()` rend la partie HTML (`Mailer::render()` la préfère au
            // texte quand les deux existent) — « lundi 6 juillet 2026 » et le
            // nom du site remplacent désormais `06/07/2026`/« Le Plateau ».
            // `html_entity_decode` : Blade échappe `'` (ENT_QUOTES) dans
            // "d'Industrie" et `&` dans le lien Maps — comparaison sur le
            // texte DÉCODÉ, pas sur l'échappement HTML en lui-même.
            $corps = html_entity_decode((string) $n->toMail($this->candidatUser)->render());
            $this->assertStringContainsString('lundi 6 juillet 2026', $corps);
            $this->assertStringContainsString('09h00', $corps);
            $this->assertStringContainsString("Chambre de Commerce et d'Industrie", $corps);
            $this->assertStringContainsString('6 avenue Joseph Anoma', $corps);
            $this->assertStringContainsString('DAEPSP', $corps);
            foreach (['score', 'barème', 'note', 'grille', 'evalue'] as $mot) {
                $this->assertStringNotContainsStringIgnoringCase($mot, $corps, "« {$mot} » ne doit pas apparaître dans le mail");
            }

            return true;
        });
        Notification::assertSentTimes(EntretienPlanifie::class, 1);
    }

    public function test_vue_texte_brut_garde_date_heure_lieu_bruts_et_lisibles(): void
    {
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'date' => '2026-07-06', 'heure' => '09:00', 'lieu' => 'Le Plateau',
        ])->assertOk();

        Notification::assertSentTo($this->candidatUser, EntretienPlanifie::class, function ($n) {
            $mail = $n->toMail($this->candidatUser);
            $texte = (string) View::make($mail->view['text'], $mail->data())->render();
            $this->assertStringContainsString('06/07/2026', $texte);
            $this->assertStringContainsString('09:00', $texte);
            $this->assertStringContainsString('Le Plateau', $texte);
            // Correctif de revue — la vue texte ne garde plus SEULEMENT
            // date/heure/lieu bruts : adresse du site et téléphone CCI-CI
            // doivent aussi y être lisibles (pas que dans le HTML).
            $this->assertStringContainsString('6 avenue Joseph Anoma', $texte);
            $this->assertStringContainsString('27 20 33 16 00', $texte);
            $this->assertStringContainsString('DAEPSP', $texte);

            return true;
        });
    }

    public function test_vue_texte_brut_contient_aussi_l_adresse_et_le_telephone_pour_le_site_cocody(): void
    {
        $evaluateur = $this->creerEvaluateur('eval-texte-cocody@casa-demo.ci');
        $candidat = $this->creerCandidat('cand-texte-cocody@casa-demo.ci');
        $candidature = $this->verrouillerDossier($this->candidatureAffectee($candidat, $evaluateur));
        Notification::fake();

        $this->actingAs($evaluateur)->putJson(
            "/api/evaluateur/candidatures/{$candidature->id}/entretien",
            ['date' => '2026-07-06', 'heure' => '09:00', 'lieu' => '2 Plateaux Vallons'],
        )->assertOk();

        Notification::assertSentTo($candidat, EntretienPlanifie::class, function ($n) use ($candidat) {
            $mail = $n->toMail($candidat);
            $texte = (string) View::make($mail->view['text'], $mail->data())->render();
            $this->assertStringContainsString('2 Plateaux Vallons', $texte);
            $this->assertStringContainsString('Rue des Jardins, Deux-Plateaux Vallon, Cocody, Abidjan', $texte);
            $this->assertStringContainsString('27 20 33 16 00', $texte);

            return true;
        });
    }

    public function test_sujet_contient_la_date_en_toutes_lettres_et_l_heure(): void
    {
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'date' => '2026-07-06', 'heure' => '09:00', 'lieu' => 'Le Plateau',
        ])->assertOk();

        Notification::assertSentTo($this->candidatUser, EntretienPlanifie::class, function ($n) {
            $sujet = $n->toMail($this->candidatUser)->subject;
            $this->assertSame('Convocation à votre entretien CASA : lundi 6 juillet 2026 à 09h00', $sujet);

            return true;
        });
    }

    public function test_lien_maps_present_pour_le_lieu_de_l_entretien(): void
    {
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'date' => '2026-07-06', 'heure' => '09:00', 'lieu' => '2 Plateaux Vallons',
        ])->assertOk();

        Notification::assertSentTo($this->candidatUser, EntretienPlanifie::class, function ($n) {
            $corps = html_entity_decode((string) $n->toMail($this->candidatUser)->render());
            $this->assertStringContainsString(SitesEntretien::lienMaps('2 Plateaux Vallons'), $corps);
            $this->assertStringContainsString('https://www.google.com/maps/search/?api=1&query=', $corps);

            return true;
        });
    }

    public function test_aucune_donnee_evaluateur_dans_le_mail_html_ou_texte(): void
    {
        // Candidat et évaluateur DÉDIÉS (le candidat/évaluateur de `setUp()` a
        // déjà une candidature active — une 2e candidature pour le même
        // candidat est refusée par l'API).
        $evaluateur = $this->creerEvaluateur('prisca.ouattara@casa-demo.ci', 'Prisca', 'Ouattara');
        $candidat = $this->creerCandidat('autre-cand-entretien@casa-demo.ci');
        $candidature = $this->verrouillerDossier(
            $this->candidatureAffectee($candidat, $evaluateur),
        );
        Notification::fake();

        $this->actingAs($evaluateur)->putJson(
            "/api/evaluateur/candidatures/{$candidature->id}/entretien",
            ['date' => '2026-07-06', 'heure' => '09:00', 'lieu' => 'Le Plateau'],
        )->assertOk();

        Notification::assertSentTo($candidat, EntretienPlanifie::class, function ($n) use ($candidat) {
            $mail = $n->toMail($candidat);
            $html = (string) $mail->render();
            $texte = (string) View::make($mail->view['text'], $mail->data())->render();
            foreach (['Prisca', 'Ouattara', 'prisca.ouattara@casa-demo.ci'] as $donnee) {
                $this->assertStringNotContainsString($donnee, $html, "« {$donnee} » (évaluateur) ne doit pas apparaître dans le HTML");
                $this->assertStringNotContainsString($donnee, $texte, "« {$donnee} » (évaluateur) ne doit pas apparaître dans le texte");
            }

            return true;
        });
    }

    public function test_replanification_declenche_entretien_replanifie_pas_un_2e_entretien_planifie(): void
    {
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'date' => '2026-07-06', 'heure' => '09:00', 'lieu' => 'Le Plateau',
        ])->assertOk();

        // Replanification : heure/lieu changent — EntretienPlanifie ne repart JAMAIS
        // une 2e fois ; c'est EntretienReplanifie (Lot 15b) qui prend le relais.
        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'date' => '2026-07-07', 'heure' => '14:00', 'lieu' => '2 Plateaux Vallons',
        ])->assertOk();

        Notification::assertSentTimes(EntretienPlanifie::class, 1);
        Notification::assertSentTimes(EntretienReplanifie::class, 1);
    }

    public function test_aucun_mail_a_la_saisie_de_presence_notes_sans_replanification(): void
    {
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'date' => '2026-07-06', 'heure' => '09:00', 'lieu' => 'Le Plateau',
        ])->assertOk();

        $this->actingAs($this->evaluateur)->putJson($this->url(), ['presence' => 'present'])->assertOk();

        Notification::assertSentTimes(EntretienPlanifie::class, 1);
        Notification::assertSentTimes(EntretienReplanifie::class, 0);
    }

    public function test_notification_est_mise_en_file_pas_envoyee_en_sync(): void
    {
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'date' => '2026-07-06', 'heure' => '09:00', 'lieu' => 'Le Plateau',
        ])->assertOk();

        Notification::assertSentTo($this->candidatUser, EntretienPlanifie::class, function ($n) {
            return in_array(ShouldQueue::class, class_implements($n), true);
        });
    }
}
