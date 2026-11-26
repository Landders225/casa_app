<?php

namespace App\Domain\Entretien;

/**
 * Convocation à l'entretien, volet e-mail — enrichit à l'AFFICHAGE les deux
 * valeurs de `entretien.lieu` par un nom de site complet, une adresse et un
 * lien Google Maps. AUCUNE migration, AUCUN changement de la valeur stockée
 * ni de `Rule::in` (`EnregistrerEntretienRequest`) ni de la contrainte CHECK
 * Postgres (`entretien_lieu_check`) : les deux clés ci-dessous sont
 * exactement les deux valeurs déjà autorisées par ces deux gardes, jamais une
 * troisième — la correspondance physique est déjà signalée dans le
 * commentaire de la migration `2026_09_06_100000_add_entretien_lieu_check`
 * (« 2 Plateaux Vallons » = Deux-Plateaux Vallon, Cocody).
 *
 * LISTE BLANCHE défensive (même patron que `StatutsRestaurables`, Lot 4) :
 * un `lieu` qui ne serait pas l'une des deux clés — aujourd'hui impossible,
 * la contrainte CHECK l'empêche — retombe sur son libellé brut plutôt que de
 * faire échouer l'envoi du mail.
 */
final class SitesEntretien
{
    /**
     * @var array<string, array{nom: string, adresse: string}>
     */
    public const SITES = [
        'Le Plateau' => [
            'nom' => "Chambre de Commerce et d'Industrie de Côte d'Ivoire (CCI-CI)",
            'adresse' => '6 avenue Joseph Anoma, Plateau, Abidjan',
        ],
        '2 Plateaux Vallons' => [
            'nom' => 'Centre de Formation Consulaire de la CCI-CI',
            'adresse' => 'Rue des Jardins, Deux-Plateaux Vallon, Cocody, Abidjan',
        ],
    ];

    /**
     * @return array{nom: string, adresse: string}
     */
    public static function pour(string $lieu): array
    {
        return self::SITES[$lieu] ?? ['nom' => $lieu, 'adresse' => ''];
    }

    /**
     * URL de recherche Google Maps par adresse (aucune coordonnée inventée) —
     * schéma officiel `maps/search/?api=1&query=`, aucune clé API requise.
     */
    public static function lienMaps(string $lieu): string
    {
        $site = self::pour($lieu);
        $requete = trim($site['nom'].', '.$site['adresse'], ' ,');

        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($requete);
    }
}
