<?php

declare(strict_types=1);

namespace App\Exercise;

/** Repérage, géométrie plane et volumes, adaptés à la progression scolaire. */
final class GradeSpaceChallenges
{
    /** @return array{story:string,table:null,steps:list<array<string,mixed>>} */
    public static function build(int $mode, int $rank, int $a, int $b, int $c, int $d, int $v): array
    {
        return match ($mode) {
            0 => self::travel($rank, $a, $b, $c, $d, $v),
            1 => self::shapes($rank, $a, $b, $c, $v),
            default => self::volume($rank, $a, $b, $c, $v),
        };
    }

    private static function travel(int $rank, int $a, int $b, int $c, int $d, int $v): array
    {
        if ($rank === 11) {
            $u1 = 2 + $a % 6;
            $u2 = 2 + $b % 6;
            $u3 = 2 + $c % 6;
            $dot = 2 * $u1 + $u2 + 3 * $u3;
            $norm2 = $u1 * $u1 + $u2 * $u2 + $u3 * $u3;
            return GradeSteps::pack(
                "Dans l'espace, on considère u = ($u1 ; $u2 ; $u3) et v = (2 ; 1 ; 3). Le produit scalaire se calcule composante par composante, puis par addition.",
                [
                    GradeSteps::number('first', 'Quelle est la première contribution au produit scalaire ?', 2 * $u1,
                        "Premières coordonnées : $u1 × 2 = ".(2 * $u1)."."),
                    GradeSteps::number('norm', 'Combien vaut la norme de u au carré ?', $norm2,
                        "{$u1}² + {$u2}² + {$u3}² = $norm2."),
                    GradeSteps::number('dot', 'Quel est le produit scalaire u·v ?', $dot,
                        "2 × $u1 + $u2 + 3 × $u3 = $dot.", 2),
                    GradeSteps::choice('method', 'Quelle formule correspond au produit scalaire en dimension trois ?', 'a', [
                        'a' => 'Somme des produits des coordonnées correspondantes',
                        'b' => 'Produit des normes sans autre condition',
                        'c' => 'Somme des trois premières coordonnées',
                    ], 'On multiplie les composantes correspondantes, puis on ajoute les trois résultats.'),
                ],
            );
        }

        if ($rank >= 9) {
            $ux = 2 + $a % 7;
            $uy = 2 + $b % 6;
            $vx = 2 + $c % 5;
            $vy = 2 + $d % 5;
            $x = $ux + $vx;
            $y = $uy + $vy;
            $dot = $ux * $vx + $uy * $vy;
            return GradeSteps::pack(
                "Dans un repère, le déplacement u = ($ux ; $uy) est suivi de v = ($vx ; $vy). On peut calculer leur somme et utiliser le produit scalaire.",
                [
                    GradeSteps::number('x', 'Quelle est la coordonnée horizontale de u+v ?', $x,
                        "$ux + $vx = $x."),
                    GradeSteps::number('y', 'Quelle est la coordonnée verticale de u+v ?', $y,
                        "$uy + $vy = $y."),
                    GradeSteps::number('dot', 'Quel est le produit scalaire u·v ?', $dot,
                        "$ux × $vx + $uy × $vy = $dot.", 2),
                    GradeSteps::choice('method', 'Comment additionne-t-on deux vecteurs ?', 'c', [
                        'a' => 'En multipliant toutes les coordonnées',
                        'b' => 'En conservant uniquement le premier vecteur',
                        'c' => 'En ajoutant séparément les coordonnées correspondantes',
                    ], 'On additionne les abscisses et les ordonnées séparément.'),
                ],
            );
        }

        if ($rank >= 4) {
            $startX = $a;
            $startY = $b;
            $right = 2 + $c % 6;
            $up = 2 + $d % 5;
            $left = 1 + $v % 3;
            $after = $startX + $right;
            $end = $after - $left;
            return GradeSteps::pack(
                "Un robot démarre en ($startX ; $startY). Il avance de $right cases vers la droite, de $up vers le haut, puis de $left vers la gauche. On suit x horizontalement et y verticalement.",
                [
                    GradeSteps::number('xright', 'Quel est x après le déplacement vers la droite ?', $after,
                        "$startX + $right = $after."),
                    GradeSteps::number('yup', 'Quel est y après la montée ?', $startY + $up,
                        "$startY + $up = ".($startY + $up)."."),
                    GradeSteps::number('xend', 'Quelle est l’abscisse finale x ?', $end,
                        "$after − $left = $end.", 2),
                    GradeSteps::choice('method', 'Quel mouvement modifie uniquement x ?', 'a', [
                        'a' => 'Avancer horizontalement',
                        'b' => 'Avancer verticalement',
                        'c' => 'Ne pas bouger',
                    ], 'Un déplacement horizontal modifie x, mais pas y.'),
                ],
            );
        }

        $start = 2 + $a % 6;
        $right = 2 + $b % 5;
        $left = 1 + $c % 3;
        $after = $start + $right;
        $end = $after - $left;
        return GradeSteps::pack(
            "Sur une piste numérotée, un hérisson commence sur la case $start. Il avance de $right cases, puis recule de $left cases. Pour ne pas se tromper, dessine mentalement la piste.",
            [
                GradeSteps::number('start', 'Sur quelle case commence le hérisson ?', $start,
                    "La case de départ est $start."),
                GradeSteps::number('after', 'Sur quelle case est-il après avoir avancé ?', $after,
                    "$start + $right = $after."),
                GradeSteps::number('end', 'Sur quelle case termine-t-il ?', $end,
                    "$after − $left = $end.", 2),
                GradeSteps::choice('method', 'Quel calcul correspond au recul ?', 'b', [
                    'a' => 'Une addition',
                    'b' => 'Une soustraction',
                    'c' => 'Une multiplication',
                ], 'Sur une ligne numérotée, reculer fait diminuer le nombre.'),
            ],
        );
    }

    private static function shapes(int $rank, int $a, int $b, int $c, int $v): array
    {
        if ($rank === 11) {
            $cx = $a;
            $cy = $b;
            $radius = 2 + $c % 5;
            $square = $radius ** 2;
            return GradeSteps::pack(
                "Le cercle a pour centre C($cx ; $cy) et pour rayon $radius. Son équation est (x − $cx)² + (y − $cy)² = $square. Cherche les points extrêmes horizontaux.",
                [
                    GradeSteps::number('right', 'Quelle est l’abscisse du point le plus à droite ?', $cx + $radius,
                        "$cx + $radius = ".($cx + $radius)."."),
                    GradeSteps::number('left', 'Quelle est l’abscisse du point le plus à gauche ?', $cx - $radius,
                        "$cx − $radius = ".($cx - $radius)."."),
                    GradeSteps::number('square', 'Quel est le coefficient de π dans l’aire du disque ?', $square,
                        "A = πr², donc A = $square π.", 2),
                    GradeSteps::choice('method', 'Quelle propriété caractérise tous les points du cercle ?', 'a', [
                        'a' => 'Ils sont à distance constante du centre',
                        'b' => 'Ils ont tous la même abscisse',
                        'c' => 'Ils sont tous sur une même droite',
                    ], 'La distance au centre est égale au rayon en tout point du cercle.'),
                ],
            );
        }

        if ($rank === 10) {
            $side = 5 + ($a + $v) % 8;
            $perimeter = 4 * $side;
            $square = $side * $side;
            $near = ($side - 1) * ($side + 1);
            return GradeSteps::pack(
                "Parmi les rectangles de périmètre $perimeter cm, compare un carré de côté $side cm avec un rectangle de côtés ".($side - 1)." cm et ".($side + 1)." cm.",
                [
                    GradeSteps::number('square', 'Quelle est l’aire du carré ?', $square,
                        "$side × $side = $square cm²."),
                    GradeSteps::number('near', 'Quelle est l’aire du rectangle voisin ?', $near,
                        "(".($side - 1).") × (".($side + 1).") = $near cm²."),
                    GradeSteps::number('gap', 'De combien l’aire du carré dépasse-t-elle l’autre ?', 1,
                        "$square − $near = 1 cm².", 2),
                    GradeSteps::choice('method', 'À périmètre fixé, quelle forme maximise l’aire ?', 'b', [
                        'a' => 'Un rectangle de plus en plus allongé',
                        'b' => 'Le carré',
                        'c' => 'Un triangle rectangle',
                    ], 'Le produit longueur × largeur est maximal lorsque les deux côtés du rectangle sont égaux.'),
                ],
            );
        }

        if ($rank >= 8) {
            $factor = 1 + ($a + $v) % 7;
            $legA = 3 * $factor;
            $legB = 4 * $factor;
            $hypo = 5 * $factor;
            return GradeSteps::pack(
                "Un triangle est rectangle. Ses deux côtés perpendiculaires mesurent $legA cm et $legB cm. On cherche la longueur du côté opposé à l'angle droit.",
                [
                    GradeSteps::number('squarea', 'Quel est le carré du premier côté ?', $legA * $legA,
                        "{$legA}² = ".($legA * $legA)."."),
                    GradeSteps::number('squareb', 'Quel est le carré du second côté ?', $legB * $legB,
                        "{$legB}² = ".($legB * $legB)."."),
                    GradeSteps::number('hypo', 'Quelle est la longueur de l’hypoténuse ?', $hypo,
                        "√(".($legA * $legA + $legB * $legB).") = $hypo cm.", 2),
                    GradeSteps::choice('method', 'Quelle relation du théorème de Pythagore convient ?', 'c', [
                        'a' => 'Hypoténuse = somme des deux côtés',
                        'b' => 'Hypoténuse² = différence des carrés',
                        'c' => 'Hypoténuse² = somme des carrés des deux autres côtés',
                    ], 'Dans un triangle rectangle, le carré de l’hypoténuse est la somme des deux autres carrés.'),
                ],
            );
        }

        if ($rank >= 6) {
            $base = 2 * (2 + $a % 6);
            $height = 2 + $b % 6;
            $rectangle = $base * $height;
            $triangle = intdiv($rectangle, 2);
            return GradeSteps::pack(
                "Un parc triangulaire possède une base de $base m et une hauteur de $height m. La base et la hauteur définissent un rectangle deux fois plus grand.",
                [
                    GradeSteps::number('base', 'Quelle est la longueur de la base ?', $base,
                        "La base mesure $base m."),
                    GradeSteps::number('rectangle', 'Quelle serait l’aire du rectangle base × hauteur ?', $rectangle,
                        "$base × $height = $rectangle m²."),
                    GradeSteps::number('triangle', 'Quelle est l’aire du triangle ?', $triangle,
                        "$rectangle ÷ 2 = $triangle m².", 2),
                    GradeSteps::choice('method', 'Quelle formule donne l’aire d’un triangle ?', 'b', [
                        'a' => 'Base + hauteur',
                        'b' => 'Base × hauteur ÷ 2',
                        'c' => 'Base × hauteur × 2',
                    ], 'Un triangle occupe la moitié du rectangle formé par sa base et sa hauteur.'),
                ],
            );
        }

        $length = $rank <= 1 ? 3 + $a % 4 : $a + 3;
        $width = $rank <= 1 ? 2 + $b % 3 : $b + 2;
        $pair = $length + $width;
        $perimeter = 2 * $pair;
        $area = $length * $width;

        if ($rank <= 1) {
            return GradeSteps::pack(
                "Un jardin rectangulaire a deux grands côtés de $length cases et deux petits côtés de $width cases. On compte toutes les cases du contour.",
                [
                    GradeSteps::number('pair', 'Combien de cases sur un grand et un petit côté réunis ?', $pair,
                        "$length + $width = $pair."),
                    GradeSteps::number('pairs', 'Combien de paires de côtés contient ce rectangle ?', 2,
                        'Il y a deux grands et deux petits côtés.'),
                    GradeSteps::number('perimeter', 'Quelle est la longueur de tout le contour ?', $perimeter,
                        "$pair + $pair = $perimeter cases.", 2),
                    GradeSteps::choice('method', 'Qu’appelle-t-on le contour d’une figure ?', 'a', [
                        'a' => 'La longueur des côtés tout autour',
                        'b' => 'Le nombre de cases à l’intérieur',
                        'c' => 'La couleur du jardin',
                    ], 'Le contour suit les bords de la figure.'),
                ],
            );
        }

        return GradeSteps::pack(
            "Un terrain rectangulaire mesure $length m de long et $width m de large. Il faut calculer sa bordure ainsi que toute sa surface.",
            [
                GradeSteps::number('pair', 'Combien mesure une longueur plus une largeur ?', $pair,
                    "$length + $width = $pair m."),
                GradeSteps::number('perimeter', 'Quel est son périmètre ?', $perimeter,
                    "2 × ($length + $width) = $perimeter m."),
                GradeSteps::number('area', 'Quelle est son aire en m² ?', $area,
                    "$length × $width = $area m².", 2),
                GradeSteps::choice('method', 'Quelle formule donne l’aire d’un rectangle ?', 'c', [
                    'a' => '2 × (longueur + largeur)',
                    'b' => 'Longueur − largeur',
                    'c' => 'Longueur × largeur',
                ], 'L’aire mesure la surface intérieure, contrairement au périmètre.'),
            ],
        );
    }

    private static function volume(int $rank, int $a, int $b, int $c, int $v): array
    {
        if ($rank === 11) {
            $factor = 1 + $a % 4;
            $limit = 3 * (1 + $v % 3);
            $section = $factor * $limit * $limit;
            $integral = intdiv($limit ** 3, 3);
            $volume = $factor * $integral;
            return GradeSteps::pack(
                "Un solide a pour aire de section à l’abscisse x la fonction A(x) = $factor x² cm². Son volume entre x = 0 et x = $limit est l’intégrale de A(x) sur cet intervalle.",
                [
                    GradeSteps::number('section', "Quelle aire vaut A($limit) ?", $section,
                        "$factor × {$limit}² = $section cm²."),
                    GradeSteps::number('basic', "Combien vaut l’intégrale de x² entre 0 et $limit ?", $integral,
                        "L’intégrale de x² est x³/3 : {$limit}³/3 = $integral."),
                    GradeSteps::number('volume', 'Quel volume total obtient-on en cm³ ?', $volume,
                        "On multiplie l'intégrale précédente par $factor : $volume cm³.", 2),
                    GradeSteps::choice('method', 'Pourquoi intégrer une aire de section ?', 'b', [
                        'a' => 'Pour obtenir seulement le périmètre',
                        'b' => 'Pour accumuler les volumes des tranches fines',
                        'c' => 'Pour effacer la hauteur du solide',
                    ], 'L’intégrale additionne les volumes infinitésimaux des sections.'),
                ],
            );
        }

        if ($rank === 10) {
            $side = 2 * (5 + $a % 5);
            $cut = 1 + $v % 2;
            $base = $side - 2 * $cut;
            $area = $base ** 2;
            $volume = $area * $cut;
            return GradeSteps::pack(
                "Une feuille carrée de côté $side cm sert à fabriquer une boîte sans couvercle. On découpe dans ses quatre coins des carrés de côté $cut cm puis on replie les bords.",
                [
                    GradeSteps::number('side', 'Quel côté reste-t-il pour le fond ?', $base,
                        "$side − 2 × $cut = $base cm."),
                    GradeSteps::number('area', 'Quelle est l’aire du fond ?', $area,
                        "$base × $base = $area cm²."),
                    GradeSteps::number('volume', 'Quel est le volume de la boîte ?', $volume,
                        "$area × hauteur $cut = $volume cm³.", 2),
                    GradeSteps::choice('method', 'Quelle relation donne le volume de la boîte ?', 'c', [
                        'a' => 'Périmètre du fond × hauteur',
                        'b' => 'Aire du fond + hauteur',
                        'c' => 'Aire du fond × hauteur',
                    ], 'La boîte est un pavé droit : volume = aire de base × hauteur.'),
                ],
            );
        }

        if ($rank >= 7) {
            $radius = 2 + $v % 3;
            $height = 3 + $b % 6;
            $radiusSquare = $radius ** 2;
            $coefficient = $radiusSquare * $height;
            return GradeSteps::pack(
                "Une cuve cylindrique a pour rayon $radius cm et pour hauteur $height cm. On exprime son volume sous la forme « nombre × π » pour garder un résultat exact.",
                [
                    GradeSteps::number('radius', 'Combien vaut le carré du rayon ?', $radiusSquare,
                        "{$radius}² = $radiusSquare."),
                    GradeSteps::number('height', 'Quelle est la hauteur du cylindre ?', $height,
                        "Elle est égale à $height cm."),
                    GradeSteps::number('coefficient', 'Quel est le coefficient de π dans le volume ?', $coefficient,
                        "V = π × $radiusSquare × $height = $coefficient π cm³.", 2),
                    GradeSteps::choice('method', 'Quelle formule donne le volume d’un cylindre ?', 'a', [
                        'a' => 'π × rayon² × hauteur',
                        'b' => '2 × π × rayon',
                        'c' => 'Longueur × largeur',
                    ], 'On multiplie l’aire circulaire du fond par la hauteur.'),
                ],
            );
        }

        if ($rank >= 3) {
            $length = 2 + $a % 8;
            $width = 2 + $b % 6;
            $height = 2 + $c % 5;
            $base = $length * $width;
            $volume = $base * $height;
            return GradeSteps::pack(
                "Un pavé droit est composé de cubes-unités, avec $length cubes en longueur, $width en largeur et $height couches superposées.",
                [
                    GradeSteps::number('base', 'Combien de cubes contient une couche ?', $base,
                        "$length × $width = $base cubes."),
                    GradeSteps::number('height', 'Combien de couches sont empilées ?', $height,
                        "Il y a $height couches."),
                    GradeSteps::number('volume', 'Combien de cubes-unités contient tout le pavé ?', $volume,
                        "$base × $height = $volume cubes.", 2),
                    GradeSteps::choice('method', 'Quelle formule donne le volume d’un pavé droit ?', 'b', [
                        'a' => 'Longueur + largeur + hauteur',
                        'b' => 'Longueur × largeur × hauteur',
                        'c' => '2 × (longueur + largeur)',
                    ], 'La base contient longueur × largeur cubes ; on multiplie par le nombre de couches.'),
                ],
            );
        }

        $rows = 2 + $a % 3;
        $each = 2 + $b % 3;
        $total = $rows * $each;
        return GradeSteps::pack(
            "Un robot construit une petite tour : il pose $rows rangées identiques de $each cubes chacune. On veut connaître le nombre total de cubes utilisés.",
            [
                GradeSteps::number('rows', 'Combien y a-t-il de rangées ?', $rows,
                    "Le robot construit $rows rangées."),
                GradeSteps::number('each', 'Combien de cubes dans une rangée ?', $each,
                    "Une rangée comporte $each cubes."),
                GradeSteps::number('total', 'Combien de cubes pour toute la construction ?', $total,
                    "On ajoute $each, $rows fois : $total cubes.", 2),
                GradeSteps::choice('method', 'Comment compter rapidement les cubes ?', 'c', [
                    'a' => 'Compter seulement la première rangée',
                    'b' => 'Retirer les cubes de la dernière rangée',
                    'c' => 'Additionner les rangées de même taille',
                ], 'Toutes les rangées contiennent le même nombre de cubes.'),
            ],
        );
    }
}
