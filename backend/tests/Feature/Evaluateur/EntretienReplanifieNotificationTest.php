<?php

namespace Tests\Feature\Evaluateur;

use App\Domain\Entretien\SitesEntretien;
use App\Models\Candidature;
use App\Models\User;
use App\Notifications\EntretienReplanifie;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * Lot 15b — mail de modification d'un entretien déjà planifié.
 *
 * Se déclenche UNIQUEMENT quand au moins une des 3 valeurs date/heure/lieu
 * change réellement sur un entretien qui EXISTAIT déjà (comparaison
 * normalisée — cf. `EntretienController::update`). Contenu : uniquement
 * date/heure/lieu, jamais de score ou de barème (même garde-fou que
 * `EntretienPlanifie`, ADR-33).
 *
 * Lot entretien-html — `toMail()` devenu MULTIPART, même traitement et même
 * justification des modifications que `EntretienPlanifieNotificationTest` :
 * `test_mail_envoye_si_la_date_change` garde ses 2 assertions « pas de
 * score/barème » et « reprogrammé » à l'identique, seules les valeurs
 * littérales date/lieu changent (HTML enrichi, plus `06/07/2026`/« Le
 * Plateau » bruts) ; `test_canal_database_sans_score_ni_barème` reste
 * INTACTE (le canal `database`, hors périmètre de ce lot, n'est pas touché).
 * Nouveaux tests : vue texte, sujet, lien Maps, mention explicite qu'il
 * s'agit d'une MODIFICATION (pas une nouvelle convocation), anti-fuite
 * évaluateur (jamais vérifié jusqu'ici pour cette classe).
 */
class EntretienReplanifieNotificationTest extends TestCase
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
        $this->evaluateur = $this->creerEvaluateur('eval-replanif@casa-demo.ci');
        $this->candidatUser = $this->creerCandidat('cand-replanif@casa-demo.ci');
        $this->candidature = $this->verrouillerDossier(
            $this->candidatureAffectee($this->candidatUser, $this->evaluateur),
        );
    }

    private function url(string $suffixe = ''): string
    {
        return "/api/evaluateur/candidatures/{$this->candidature->id}/entretien{$suffixe}";
    }

    private function planifier(string $date = '2026-07-06', string $heure = '09:00', string $lieu = 'Le Plateau'): void
    {
        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'date' => $date, 'heure' => $heure, 'lieu' => $lieu,
        ])->assertOk();
    }

    public function test_mail_envoye_si_la_date_change(): void
    {
        $this->planifier();
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'date' => '2026-07-10', 'heure' => '09:00', 'lieu' => 'Le Plateau',
        ])->assertOk();

        Notification::assertSentTo($this->candidatUser, EntretienReplanifie::class, function ($n) {
            // `render()` rend le HTML — `10/07/2026`/« Le Plateau » bruts
            // remplacés par la date en toutes lettres + le nom/adresse réels
            // du site (même raison que `EntretienPlanifieNotificationTest`).
            $corps = html_entity_decode((string) $n->toMail($this->candidatUser)->render());
            $this->assertStringContainsString('vendredi 10 juillet 2026', $corps);
            $this->assertStringContainsString('09h00', $corps);
            $this->assertStringContainsString("Chambre de Commerce et d'Industrie", $corps);
            $this->assertStringContainsString('reprogrammé', mb_strtolower($corps));
            $this->assertStringContainsString('DAEPSP', $corps);
            foreach (['score', 'barème', 'note', 'grille', 'evalue'] as $mot) {
                $this->assertStringNotContainsStringIgnoringCase($mot, $corps, "« {$mot} » ne doit pas apparaître dans le mail");
            }

            return true;
        });
        Notification::assertSentTimes(EntretienReplanifie::class, 1);
    }

    public function test_vue_texte_brut_garde_date_heure_lieu_bruts_et_lisibles(): void
    {
        $this->planifier();
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'date' => '2026-07-10', 'heure' => '09:00', 'lieu' => 'Le Plateau',
        ])->assertOk();

        Notification::assertSentTo($this->candidatUser, EntretienReplanifie::class, function ($n) {
            $mail = $n->toMail($this->candidatUser);
            $texte = (string) View::make($mail->view['text'], $mail->data())->render();
            $this->assertStringContainsString('10/07/2026', $texte);
            $this->assertStringContainsString('09:00', $texte);
            $this->assertStringContainsString('Le Plateau', $texte);
            $this->assertStringContainsString('REPROGRAMMÉ', $texte);
            // Correctif de revue — adresse du site et téléphone CCI-CI
            // doivent aussi être lisibles dans la vue texte (pas seulement
            // dans le HTML).
            $this->assertStringContainsString('6 avenue Joseph Anoma', $texte);
            $this->assertStringContainsString('27 20 33 16 00', $texte);
            $this->assertStringContainsString('DAEPSP', $texte);

            return true;
        });
    }

    public function test_vue_texte_brut_contient_aussi_l_adresse_et_le_telephone_pour_le_site_cocody(): void
    {
        $this->planifier();
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), ['lieu' => '2 Plateaux Vallons'])->assertOk();

        Notification::assertSentTo($this->candidatUser, EntretienReplanifie::class, function ($n) {
            $mail = $n->toMail($this->candidatUser);
            $texte = (string) View::make($mail->view['text'], $mail->data())->render();
            $this->assertStringContainsString('2 Plateaux Vallons', $texte);
            $this->assertStringContainsString('Rue des Jardins, Deux-Plateaux Vallon, Cocody, Abidjan', $texte);
            $this->assertStringContainsString('27 20 33 16 00', $texte);

            return true;
        });
    }

    public function test_sujet_et_corps_precisent_qu_il_s_agit_d_une_modification_de_convocation(): void
    {
        $this->planifier();
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'date' => '2026-07-10', 'heure' => '09:00', 'lieu' => 'Le Plateau',
        ])->assertOk();

        Notification::assertSentTo($this->candidatUser, EntretienReplanifie::class, function ($n) {
            $sujet = $n->toMail($this->candidatUser)->subject;
            $this->assertSame('Modification de votre convocation CASA : vendredi 10 juillet 2026 à 09h00', $sujet);

            $corps = html_entity_decode((string) $n->toMail($this->candidatUser)->render());
            $this->assertStringContainsString('MODIFICATION de votre convocation', $corps);
            $this->assertStringContainsString('REMPLACENT ceux qui vous avaient été communiqués précédemment', $corps);

            return true;
        });
    }

    public function test_lien_maps_present_pour_le_nouveau_lieu(): void
    {
        $this->planifier();
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), ['lieu' => '2 Plateaux Vallons'])->assertOk();

        Notification::assertSentTo($this->candidatUser, EntretienReplanifie::class, function ($n) {
            $corps = html_entity_decode((string) $n->toMail($this->candidatUser)->render());
            $this->assertStringContainsString(SitesEntretien::lienMaps('2 Plateaux Vallons'), $corps);

            return true;
        });
    }

    public function test_aucune_donnee_evaluateur_dans_le_mail_html_ou_texte(): void
    {
        $evaluateur = $this->creerEvaluateur('romaric.kouassi@casa-demo.ci', 'Romaric', 'Kouassi');
        $candidat = $this->creerCandidat('autre-cand-replanif@casa-demo.ci');
        $candidature = $this->verrouillerDossier(
            $this->candidatureAffectee($candidat, $evaluateur),
        );
        $this->actingAs($evaluateur)->putJson(
            "/api/evaluateur/candidatures/{$candidature->id}/entretien",
            ['date' => '2026-07-06', 'heure' => '09:00', 'lieu' => 'Le Plateau'],
        )->assertOk();
        Notification::fake();

        $this->actingAs($evaluateur)->putJson(
            "/api/evaluateur/candidatures/{$candidature->id}/entretien",
            ['date' => '2026-07-10', 'heure' => '09:00', 'lieu' => 'Le Plateau'],
        )->assertOk();

        Notification::assertSentTo($candidat, EntretienReplanifie::class, function ($n) use ($candidat) {
            $mail = $n->toMail($candidat);
            $html = (string) $mail->render();
            $texte = (string) View::make($mail->view['text'], $mail->data())->render();
            foreach (['Romaric', 'Kouassi', 'romaric.kouassi@casa-demo.ci'] as $donnee) {
                $this->assertStringNotContainsString($donnee, $html, "« {$donnee} » (évaluateur) ne doit pas apparaître dans le HTML");
                $this->assertStringNotContainsString($donnee, $texte, "« {$donnee} » (évaluateur) ne doit pas apparaître dans le texte");
            }

            return true;
        });
    }

    public function test_mail_envoye_si_seule_l_heure_change(): void
    {
        $this->planifier();
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), ['heure' => '15:00'])->assertOk();

        Notification::assertSentTimes(EntretienReplanifie::class, 1);
    }

    public function test_mail_envoye_si_seul_le_lieu_change(): void
    {
        $this->planifier();
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), ['lieu' => '2 Plateaux Vallons'])->assertOk();

        Notification::assertSentTimes(EntretienReplanifie::class, 1);
    }

    public function test_aucun_mail_si_date_heure_lieu_renvoyes_identiques(): void
    {
        $this->planifier();
        Notification::fake();

        // Même valeurs, envoyées à nouveau — aucun changement réel.
        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'date' => '2026-07-06', 'heure' => '09:00', 'lieu' => 'Le Plateau',
        ])->assertOk();

        Notification::assertSentTimes(EntretienReplanifie::class, 0);
    }

    public function test_aucun_mail_sur_presence_observation_notes_seules(): void
    {
        $this->planifier();
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), [
            'presence' => 'present', 'observation' => 'RAS',
        ])->assertOk();

        Notification::assertSentTimes(EntretienReplanifie::class, 0);
    }

    public function test_notification_est_mise_en_file_pas_envoyee_en_sync(): void
    {
        $this->planifier();
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), ['heure' => '16:00'])->assertOk();

        Notification::assertSentTo($this->candidatUser, EntretienReplanifie::class, function ($n) {
            return in_array(ShouldQueue::class, class_implements($n), true);
        });
    }

    public function test_canal_database_sans_score_ni_barème(): void
    {
        $this->planifier();
        Notification::fake();

        $this->actingAs($this->evaluateur)->putJson($this->url(), ['lieu' => '2 Plateaux Vallons'])->assertOk();

        Notification::assertSentTo($this->candidatUser, EntretienReplanifie::class, function ($n) {
            $donnees = $n->toDatabase($this->candidatUser);
            $this->assertSame('entretien', $donnees['categorie']);
            $this->assertStringContainsString('2 Plateaux Vallons', $donnees['message']);
            foreach (['score', 'barème', 'note', 'grille'] as $mot) {
                $this->assertStringNotContainsStringIgnoringCase($mot, (string) json_encode($donnees), "« {$mot} » ne doit pas apparaître");
            }

            return true;
        });
    }
}
