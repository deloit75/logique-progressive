<?php

declare(strict_types=1);

namespace App\Exercise;

use InvalidArgumentException;

/**
 * 12 défis par classe, du CP à la terminale.
 * Les recettes pédagogiques restent paramétrées et les solutions ne sont
 * jamais incluses dans les jetons transmis au navigateur.
 */
final class GradeChallengeCatalog
{
    public const GRADES = ['CP', 'CE1', 'CE2', 'CM1', 'CM2', '6e', '5e', '4e', '3e', '2de', '1re', 'Tle'];
    public const CODES = ['cp', 'ce1', 'ce2', 'cm1', 'cm2', '6e', '5e', '4e', '3e', '2de', '1re', 'tle'];
    public const MODES = ['suite', 'code', 'enquete', 'marche', 'partage', 'equation', 'sondage', 'mesures', 'chance', 'trajet', 'formes', 'cubes'];
    public const ICONS = ['🔢', '🔐', '🔎', '🛍️', '🍪', '⚖️', '📊', '📏', '🎲', '🧭', '📐', '🧊'];
    public const GROUPS = ['raisonnement', 'raisonnement', 'raisonnement', 'calcul', 'calcul', 'calcul', 'donnees', 'donnees', 'donnees', 'espace', 'espace', 'espace'];

    private const DEFINITIONS = [
        'CP' => [
          'titles' => ['Le train des nombres', 'Les signes secrets', 'Qui est devant ?', 'Le marché des pommes', 'Les biscuits des amis', 'Le nombre disparu', 'Le vote des doudous', 'La course des escargots', 'Le sac de billes', 'La balade du hérisson', 'Les fenêtres du château', 'La tour de cubes'],
          'skills' => ['Reconnaître une suite de nombres', 'Associer un symbole et un nombre', 'Déduire une place dans une file', 'Résoudre un problème d\'addition', 'Former des groupes égaux', 'Trouver un terme manquant dans une addition', 'Lire un relevé de trois données', 'Comparer et ranger des mesures', 'Comparer des quantités observées', 'Suivre un déplacement sur une ligne', 'Reconnaître les côtés des formes', 'Dénombrer une construction de cubes'],
        ],
        'CE1' => [
          'titles' => ['La suite des wagons', 'Le coffre à chiffres', 'L\'ordre des explorateurs', 'Les pièces du marchand', 'La fête des parts', 'Le calcul à rebours', 'La collecte des bouchons', 'Les trois chronomètres', 'Les cartes de couleurs', 'Les flèches du pirate', 'Le jardin des formes', 'Les blocs du chantier'],
          'skills' => ['Prolonger une suite régulière', 'Lire un code à deux valeurs', 'Ordonner des indices', 'Résoudre un achat avec rendu', 'Partager par groupements', 'Retrouver une valeur inconnue', 'Additionner les données d\'un tableau', 'Comparer et calculer un écart', 'Raisonner sur les quantités d\'un tirage', 'Interpréter un déplacement', 'Calculer une longueur de contour', 'Compter par groupes égaux'],
        ],
        'CE2' => [
          'titles' => ['Le message de la fusée', 'Le cadenas logique', 'Les animaux en file', 'Les achats au marché', 'Le partage de la récolte', 'L\'opération mystère', 'Le club des lecteurs', 'Le tournoi de mesures', 'La roue des jetons', 'Le robot sur sa ligne', 'La mosaïque du palais', 'Le colis de cubes'],
          'skills' => ['Identifier un pas numérique', 'Résoudre un code de calcul', 'Utiliser des relations d\'ordre', 'Résoudre un problème de monnaie', 'Trouver le quotient et le reste', 'Utiliser les opérations inverses', 'Comparer et totaliser un relevé', 'Calculer une moyenne simple', 'Lire les cas possibles d\'un jeu', 'Combiner plusieurs déplacements', 'Calculer un périmètre', 'Calculer un nombre de cubes'],
        ],
        'CM1' => [
          'titles' => ['Les pas du géant', 'Les coordonnées secrètes', 'Les places du théâtre', 'La caisse du cinéma', 'Les parts du pique-nique', 'La balance de l\'atelier', 'L\'enquête du journal', 'Les records d\'athlétisme', 'Les tirages du jeu', 'Le parcours du drone', 'Les enclos du zoo', 'L\'entrepôt de cartons'],
          'skills' => ['Comprendre une régularité additive', 'Décomposer une expression numérique', 'Ordonner trois possibilités', 'Enchaîner multiplication et soustraction', 'Comparer des fractions unitaires', 'Isoler une inconnue simple', 'Lire les résultats d\'un sondage', 'Calculer une moyenne de mesures', 'Compter des issues équiprobables simples', 'Se repérer par coordonnées', 'Calculer aire et périmètre', 'Calculer le volume d\'un pavé droit'],
        ],
        'CM2' => [
          'titles' => ['La série de l\'astronaute', 'Le code du phare', 'L\'ordre des navigateurs', 'Les tarifs de l\'aquarium', 'La recette partagée', 'L\'énigme des inconnues', 'Les chiffres de la cantine', 'Les relevés météo', 'Les cartes du hasard', 'Les coordonnées du trésor', 'La serre géométrique', 'Les caisses empilées'],
          'skills' => ['Poursuivre une suite à plusieurs étapes', 'Vérifier une expression à plusieurs opérations', 'Déduire une attribution par élimination', 'Calculer une remise et une dépense', 'Prendre une fraction d\'une quantité', 'Résoudre un problème à inconnue', 'Interpréter des données et des écarts', 'Comparer moyenne et étendue', 'Distinguer possible et probable', 'Calculer une translation sur un repère', 'Comparer aire et périmètre', 'Décomposer un pavé en cubes unités'],
        ],
        '6e' => [
          'titles' => ['La suite de la planète', 'Les symboles du laboratoire', 'Les indices du musée', 'Les tickets du festival', 'La proportion des mélanges', 'L\'équation du robot', 'La carte des enquêtes', 'Le tableau des performances', 'Les dés des explorateurs', 'Le repérage de la sonde', 'L\'aire du terrain', 'Le volume de la réserve'],
          'skills' => ['Traduire une suite numérique en règle', 'Évaluer une expression littérale simple', 'Argumenter par élimination', 'Calculer un coût proportionnel', 'Utiliser une proportion de mélange', 'Résoudre une égalité du premier degré', 'Calculer une fréquence sur un ensemble', 'Calculer moyenne et étendue', 'Déterminer les issues d\'une expérience', 'Placer des coordonnées', 'Calculer périmètre et aire', 'Utiliser le volume du pavé'],
        ],
        '5e' => [
          'titles' => ['Le parcours des entiers', 'Le chiffrement des signes', 'Les déductions de l\'équipe', 'Le budget du concert', 'Le partage proportionnel', 'Les nombres relatifs cachés', 'Le sondage des collégiens', 'La moyenne des expériences', 'Le jeu des probabilités', 'Le quadrillage des coordonnées', 'Les figures à construire', 'L\'aquarium du laboratoire'],
          'skills' => ['Prolonger une suite d\'entiers relatifs', 'Calculer avec des nombres relatifs', 'Combiner des contraintes logiques', 'Calculer un budget proportionnel', 'Comparer des fractions de quantités', 'Résoudre une équation avec relatifs', 'Interpréter un diagramme numérique', 'Raisonner sur une moyenne', 'Identifier une probabilité simple', 'Effectuer une translation en coordonnées', 'Calculer l\'aire d\'un triangle', 'Calculer le volume d\'un pavé'],
        ],
        '4e' => [
          'titles' => ['Les suites des énigmes', 'Le codage des expressions', 'L\'enquête des trois témoins', 'Le prix de revient', 'Les fractions en compétition', 'L\'égalité à rétablir', 'Les données du marathon', 'Les mesures en série', 'La boîte des événements', 'Le vecteur du robot', 'Le triangle mystérieux', 'Le cylindre des ingénieurs'],
          'skills' => ['Utiliser les règles d\'une suite', 'Calculer une expression avec parenthèses', 'Organiser un raisonnement déductif', 'Comparer deux tarifications', 'Opérer sur des fractions', 'Résoudre une équation distribuée', 'Calculer des pourcentages de fréquence', 'Comparer médiane, moyenne et étendue', 'Calculer une probabilité sur des issues', 'Traduire un vecteur', 'Utiliser le théorème de Pythagore', 'Utiliser le volume d\'un cylindre en fonction de π'],
        ],
        '3e' => [
          'titles' => ['Les termes du défi', 'Le code des puissances', 'Les choix de l\'équipe', 'Le bénéfice du spectacle', 'Les ratios du laboratoire', 'Les racines du coffre', 'Les fréquences d\'une enquête', 'Les statistiques du tournoi', 'Les chances au lancer', 'Le trajet du navigateur', 'La diagonale du terrain', 'Les solides du projet'],
          'skills' => ['Reconnaître une suite de puissances', 'Calculer avec des puissances', 'Dénombrer les choix possibles', 'Résoudre un problème de fonction affine', 'Calculer un taux d\'évolution', 'Résoudre une équation produit', 'Calculer une proportion en pourcentage', 'Analyser moyenne et médiane', 'Compter des issues à deux étapes', 'Calculer une distance par Pythagore', 'Calculer une diagonale', 'Comparer des volumes'],
        ],
        '2de' => [
          'titles' => ['La suite des fonctions', 'Les portes de l\'algorithme', 'Les choix ordonnés', 'La fonction de coût', 'La modélisation des portions', 'Les deux racines', 'L\'étude des populations', 'L\'analyse des séries', 'Le tirage sans remise', 'Le vecteur de déplacement', 'Le triangle des coordonnées', 'L\'atelier des volumes'],
          'skills' => ['Calculer les termes d\'une suite arithmétique', 'Évaluer une composition de fonctions', 'Dénombrer des arrangements', 'Étudier une fonction affine de coût', 'Résoudre une situation de proportionnalité', 'Résoudre une équation du second degré', 'Calculer une fréquence conditionnée', 'Étudier la dispersion d\'une série', 'Calculer un tirage sans remise', 'Utiliser des vecteurs dans le plan', 'Utiliser des coordonnées cartésiennes', 'Modéliser un volume'],
        ],
        '1re' => [
          'titles' => ['Les suites du chercheur', 'Le laboratoire des dérivées', 'Les arrangements de l\'équipe', 'Le maximum de recette', 'Les évolutions comparées', 'Le point d\'équilibre', 'L\'expérience statistique', 'La dispersion des données', 'Les combinaisons gagnantes', 'Les produits scalaires', 'Les dimensions optimales', 'La boîte sans couvercle'],
          'skills' => ['Étudier une suite géométrique', 'Évaluer la dérivée d\'un polynôme', 'Calculer des arrangements', 'Étudier l\'extremum d\'une fonction quadratique', 'Composer des évolutions en pourcentage', 'Résoudre une équation polynomiale', 'Interpréter des fréquences statistiques', 'Calculer une variance simple', 'Compter des combinaisons', 'Calculer un produit scalaire', 'Résoudre une question d\'optimisation', 'Modéliser le volume d\'une boîte'],
        ],
        'Tle' => [
          'titles' => ['Les suites géométriques', 'Les dérivées du laboratoire', 'Les choix combinatoires', 'Le modèle de croissance', 'L\'arbre des probabilités', 'L\'équation exponentielle', 'L\'échantillonnage', 'L\'espérance des résultats', 'Les probabilités conditionnelles', 'Les vecteurs de l\'espace', 'Les coordonnées du cercle', 'Les volumes intégrés'],
          'skills' => ['Étudier une suite géométrique et sa somme', 'Dériver une fonction polynomiale', 'Dénombrer des combinaisons', 'Étudier une croissance exponentielle', 'Raisonner sur une probabilité conditionnelle', 'Résoudre une équation exponentielle', 'Étudier une moyenne sur un échantillon', 'Calculer une espérance', 'Calculer une probabilité sachant un événement', 'Calculer un produit scalaire dans l\'espace', 'Utiliser l\'équation d\'un cercle', 'Calculer une intégrale géométrique'],
        ],
    ];

    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        $catalog = [];
        foreach (self::GRADES as $index => $grade) {
            foreach (self::MODES as $modeIndex => $mode) {
                $slug = self::CODES[$index].'-'.$mode;
                $catalog[$slug] = [
                    'title' => self::DEFINITIONS[$grade]['titles'][$modeIndex],
                    'level' => $grade,
                    'badge_grades' => [$grade],
                    'subject' => match (intdiv($modeIndex, 3)) {
                        0 => 'Raisonnement et logique',
                        1 => 'Calcul et problèmes',
                        2 => 'Données et probabilités',
                        default => 'Espace et géométrie',
                    },
                    'skill' => self::DEFINITIONS[$grade]['skills'][$modeIndex],
                    'duration' => min(10, 5 + intdiv($index, 3) + ($modeIndex % 3)),
                    'version' => 1,
                    'icon' => self::ICONS[$modeIndex],
                ];
            }
        }

        return $catalog;
    }

    /** @return array{grade:string,index:int,mode:string,group:string}|null */
    public static function identify(string $slug): ?array
    {
        $parts = explode('-', $slug, 2);
        if (count($parts) !== 2) {
            return null;
        }
        $index = array_search($parts[0], self::CODES, true);
        $mode = array_search($parts[1], self::MODES, true);
        if ($index === false || $mode === false) {
            return null;
        }

        return ['grade' => self::GRADES[$index], 'index' => $index,
            'mode' => self::MODES[$mode], 'group' => self::GROUPS[$mode]];
    }

    /** @return array<string,int> */
    public static function generate(string $slug, int $tier): array
    {
        $info = self::identify($slug);
        if ($info === null) {
            throw new InvalidArgumentException('Défi scolaire inconnu.');
        }

        $rank = $info['index'];
        $tier = max(1, min(3, $tier));
        $step = $tier - 1;

        return [
            'alpha' => random_int(2, 4) + min(9, $rank) * 2 + $step,
            'beta' => random_int(2, 5) + intdiv($rank, 2) + $step,
            'gamma' => random_int(2, 4) + intdiv($rank, 3) + $step,
            'delta' => random_int(2, 4) + $step,
            'variant' => random_int(0, 3),
            'tier' => $tier,
        ];
    }

    /**
     * @param array<string,int|string> $params
     * @return array{story:string,table:null,steps:list<array<string,mixed>>}
     */
    public static function build(string $slug, array $params): array
    {
        $info = self::identify($slug);
        if ($info === null) {
            throw new InvalidArgumentException('Défi scolaire inconnu.');
        }
        foreach (['alpha','beta','gamma','delta','variant','tier'] as $name) {
            if (!isset($params[$name]) || !is_int($params[$name])
                || $params[$name] < 0 || $params[$name] > 100) {
                throw new InvalidArgumentException('Paramètres du défi invalides.');
            }
        }
        $rank = $info['index'];
        $a = $params['alpha'];
        $b = $params['beta'];
        $c = $params['gamma'];
        $d = $params['delta'];
        $v = $params['variant'];
        $parts = [
            'suite', 'code', 'enquete',
            'marche', 'partage', 'equation',
            'sondage', 'mesures', 'chance',
            'trajet', 'formes', 'cubes',
        ];
        $mode = array_search($info['mode'], $parts, true);
        if ($mode === false) {
            throw new InvalidArgumentException('Thème du défi invalide.');
        }

        return match (intdiv($mode, 3)) {
            0 => GradeReasoningChallenges::build($mode % 3, $rank, $a, $b, $c, $d, $v),
            1 => GradeCalculChallenges::build($mode % 3, $rank, $a, $b, $c, $d, $v),
            2 => GradeDataChallenges::build($mode % 3, $rank, $a, $b, $c, $d, $v),
            3 => GradeSpaceChallenges::build($mode % 3, $rank, $a, $b, $c, $d, $v),
        };
    }
}
