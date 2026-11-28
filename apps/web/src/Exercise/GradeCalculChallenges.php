<?php

declare(strict_types=1);

namespace App\Exercise;

/** Problèmes concrets, fractions/proportions et équations progressives. */
final class GradeCalculChallenges
{
    /** @return array{story:string,table:null,steps:list<array<string,mixed>>} */
    public static function build(int $mode, int $rank, int $a, int $b, int $c, int $d, int $v): array
    {
        return match ($mode) {
            0 => self::budget($rank, $a, $b, $c, $d, $v),
            1 => self::sharing($rank, $a, $b, $c, $v),
            default => self::equation($rank, $a, $b, $c, $v),
        };
    }

    private static function budget(int $rank, int $a, int $b, int $c, int $d, int $v): array
    {
        if ($rank === 11) {
            $start = 2 + ($a + $v) % 7;
            $n1 = $start * 2;
            $n2 = $start * 4;
            $n4 = $start * 16;
            return GradeSteps::pack(
                "Une expérience multiplie sa population par deux à chaque période. Au départ, il y a $start unités : N(n) = $start × 2ⁿ. Les étapes sont les périodes n = 0, 1, 2, …",
                [
                    GradeSteps::number('first', 'Combien d’unités après une période ?', $n1,
                        "N(1) = $start × 2 = $n1."),
                    GradeSteps::number('second', 'Combien d’unités après deux périodes ?', $n2,
                        "N(2) = $start × 4 = $n2."),
                    GradeSteps::number('fourth', 'Combien d’unités après quatre périodes ?', $n4,
                        "N(4) = $start × 16 = $n4.", 2),
                    GradeSteps::choice('method', 'Quel modèle décrit cette croissance ?', 'c', [
                        'a' => 'Croissance constante de deux unités',
                        'b' => 'Croissance affine de coefficient deux',
                        'c' => 'Croissance exponentielle de base deux',
                    ], 'Multiplier par deux à chaque période produit des puissances de deux.'),
                ],
            );
        }

        if ($rank === 10) {
            $a = 1 + $a % 3;
            $m = 3 + $v % 4;
            $max = 80 + $b * 6;
            $near = $max - $a;
            return GradeSteps::pack(
                "Une entreprise modélise sa recette par R(x) = $max − $a(x − $m)², avec x entre 0 et ".($m * 2).". Aide-la à rechercher la recette maximale et le nombre d'unités correspondant.",
                [
                    GradeSteps::number('near', 'Combien vaut R('.($m - 1).') ?', $near,
                        "À distance 1 du sommet, on retire $a à $max : $near."),
                    GradeSteps::number('center', "Que vaut R($m) ?", $max,
                        "Le carré de ($m − $m) vaut zéro : R($m) = $max."),
                    GradeSteps::number('max', 'Quelle est la recette maximale ?', $max,
                        "Le terme −$a(x − $m)² est toujours négatif ou nul. Le maximum est $max.", 2),
                    GradeSteps::choice('method', 'Comment repérer ce maximum ?', 'b', [
                        'a' => 'En choisissant x = 0 sans calcul',
                        'b' => 'Au sommet de la parabole orientée vers le bas',
                        'c' => 'Quand le carré est le plus grand',
                    ], "La forme canonique rend le sommet x = $m lisible directement."),
                ],
            );
        }

        if ($rank === 9) {
            $unit = $a;
            $fixed = $b * 3;
            $two = 2 * $unit + $fixed;
            $four = 4 * $unit + $fixed;
            return GradeSteps::pack(
                "Le prix total d'une activité suit la fonction C(x) = $unit × x + $fixed € pour x personnes. Le terme $fixed € correspond aux frais fixes.",
                [
                    GradeSteps::number('fixed', 'Combien coûtent les frais fixes en euros ?', $fixed,
                        "Dans C(x), le terme indépendant de x vaut $fixed €."),
                    GradeSteps::number('two', 'Quel est le coût pour 2 personnes ?', $two,
                        "$unit × 2 + $fixed = $two €."),
                    GradeSteps::number('four', 'Quel est le coût pour 4 personnes ?', $four,
                        "$unit × 4 + $fixed = $four €.", 2),
                    GradeSteps::choice('method', 'Quelle est la nature de C(x) ?', 'a', [
                        'a' => 'Une fonction affine',
                        'b' => 'Une fonction constante',
                        'c' => 'Une fonction inverse',
                    ], 'C(x) est de la forme ax+b : c’est une fonction affine.'),
                ],
            );
        }

        if ($rank >= 6) {
            $unit = $a;
            $count = 3 + $v;
            $subtotal = $unit * $count;
            $extra = $unit * ($count + 2);
            return GradeSteps::pack(
                "Pour une sortie, chaque billet coûte $unit €. Une équipe achète $count billets. La tarification reste proportionnelle au nombre de personnes.",
                [
                    GradeSteps::number('unit', 'Quel est le prix d’un billet ?', $unit,
                        "L’énoncé donne directement $unit € par billet."),
                    GradeSteps::number('base', "Combien coûtent $count billets ?", $subtotal,
                        "$unit × $count = $subtotal €."),
                    GradeSteps::number('extra', 'Combien coûteraient '.($count + 2).' billets ?', $extra,
                        "$unit × ".($count + 2)." = $extra €.", 2),
                    GradeSteps::choice('method', 'Pourquoi la situation est-elle proportionnelle ?', 'c', [
                        'a' => 'Il y a toujours les mêmes frais fixes',
                        'b' => 'On ajoute le même montant une seule fois',
                        'c' => 'Le coût se calcule en multipliant le nombre par un prix unitaire constant',
                    ], 'Le quotient coût / nombre de billets reste égal au prix unitaire.'),
                ],
            );
        }

        if ($rank >= 2) {
            $price = 3 + $a;
            $count = 2 + $v;
            $subtotal = $price * $count;
            $discount = 1 + $d;
            $total = $subtotal - $discount;
            return GradeSteps::pack(
                "Une troupe achète $count places à $price € chacune. Une remise de $discount € s'applique UNE seule fois à l'ensemble des billets.",
                [
                    GradeSteps::number('price', 'Combien coûte une place ?', $price,
                        "Le prix unitaire est $price €."),
                    GradeSteps::number('subtotal', 'Quel est le total avant réduction ?', $subtotal,
                        "$price × $count = $subtotal €."),
                    GradeSteps::number('total', 'Quel montant faut-il payer après réduction ?', $total,
                        "$subtotal − $discount = $total €.", 2),
                    GradeSteps::choice('method', 'Quel calcul correspond à la remise ?', 'b', [
                        'a' => 'Retirer la remise à chacun des billets',
                        'b' => 'Multiplier les prix, puis retirer la remise une seule fois',
                        'c' => 'Ajouter la remise au total',
                    ], 'La réduction ne concerne qu’une seule fois l’ensemble.'),
                ],
            );
        }

        $one = 1 + $a % 5;
        $two = 1 + $b % 4;
        $total = $one + $two;
        $cash = $total + 1 + $c % 5;
        $change = $cash - $total;
        return GradeSteps::pack(
            "Au petit marché, une pomme coûte $one € et un biscuit coûte $two €. Une personne achète les deux et paie avec $cash €. Retrouve le montant à payer puis la monnaie.",
            [
                GradeSteps::number('one', 'Quel est le prix de la pomme en euros ?', $one,
                    "La pomme coûte $one €."),
                GradeSteps::number('total', 'Combien coûtent les deux achats ?', $total,
                    "$one + $two = $total €."),
                GradeSteps::number('change', 'Combien d’euros faut-il rendre ?', $change,
                    "$cash − $total = $change €.", 2),
                GradeSteps::choice('method', 'Comment calculer la monnaie ?', 'a', [
                    'a' => 'Retirer le prix total à la somme donnée',
                    'b' => 'Ajouter tous les prix à la somme donnée',
                    'c' => 'Retirer le prix de la pomme deux fois',
                ], 'La monnaie est la différence entre le paiement et la dépense.'),
            ],
        );
    }

    private static function sharing(int $rank, int $a, int $b, int $c, int $v): array
    {
        if ($rank === 11) {
            $successA = 2 * (1 + $v % 3);
            $successB = 3 + 2 * ($b % 3);
            $all = $successA + $successB;
            return GradeSteps::pack(
                "Un test utilise deux boîtes A et B, chacune contenant 10 tickets. Dans A, $successA tickets gagnent ; dans B, $successB gagnent. On choisit une boîte au hasard puis un ticket au hasard dans cette boîte.",
                [
                    GradeSteps::number('boxes', 'Combien de tickets possibles au total ?', 20,
                        'Chaque boîte contient 10 tickets, donc 20 tickets au total.'),
                    GradeSteps::number('a', 'Combien de tickets gagnants se trouvent dans A ?', $successA,
                        "Dans A, $successA des 10 tickets sont gagnants."),
                    GradeSteps::number('all', 'Combien de tickets sont gagnants dans les deux boîtes ?', $all,
                        "$successA + $successB = $all tickets.", 2),
                    GradeSteps::choice('conditional', 'Quelle expression représente P(Gagnant | Boîte A) ?', 'a', [
                        'a' => "$successA / 10",
                        'b' => "$successA / 20",
                        'c' => "$all / 10",
                    ], 'Sachant que la boîte A a été choisie, on ne compte que ses 10 tickets.'),
                ],
            );
        }

        if ($rank === 10) {
            $base = 100 * (2 + $a % 4);
            $firstRate = 10 * (1 + $v % 3);
            $after = intdiv($base * (100 + $firstRate), 100);
            $final = intdiv($after * 120, 100);
            return GradeSteps::pack(
                "Une quantité de départ vaut $base. Elle augmente de $firstRate %, puis de 20 % supplémentaires. Chaque augmentation s’applique à la nouvelle valeur, pas à l’ancienne.",
                [
                    GradeSteps::number('initial', 'Quelle était la quantité au départ ?', $base,
                        "La valeur initiale est $base."),
                    GradeSteps::number('first', "Quelle valeur après la hausse de $firstRate % ?", $after,
                        "$base × ".(100 + $firstRate)." / 100 = $after."),
                    GradeSteps::number('final', 'Quelle valeur après la seconde hausse de 20 % ?', $final,
                        "$after × 120 / 100 = $final.", 2),
                    GradeSteps::choice('method', 'Comment combiner les évolutions ?', 'c', [
                        'a' => 'Additionner uniquement les pourcentages',
                        'b' => 'Repartir à chaque fois de la valeur initiale',
                        'c' => 'Multiplier successivement par les coefficients correspondants',
                    ], 'Des pourcentages successifs se combinent avec leurs coefficients multiplicateurs.'),
                ],
            );
        }

        if ($rank === 9) {
            $unit = 2 + $b % 5;
            $count = 3 + $v % 3;
            $price = $unit * $count;
            $newCount = $count + 3;
            $newPrice = $unit * $newCount;
            return GradeSteps::pack(
                "Une recette doit conserver ses proportions. $count portions demandent $price g d'un ingrédient, en quantité strictement proportionnelle au nombre de portions.",
                [
                    GradeSteps::number('unit', 'Combien de grammes par portion ?', $unit,
                        "$price ÷ $count = $unit g."),
                    GradeSteps::number('count', 'Combien de portions dans la recette de départ ?', $count,
                        "La recette comporte $count portions."),
                    GradeSteps::number('new', "Quelle masse pour $newCount portions ?", $newPrice,
                        "$unit × $newCount = $newPrice g.", 2),
                    GradeSteps::choice('method', 'Quelle relation est correcte ?', 'a', [
                        'a' => 'Masse = quantité par portion × nombre de portions',
                        'b' => 'Masse = nombre de portions + quantité par portion',
                        'c' => 'La masse ne dépend pas du nombre de portions',
                    ], 'Une relation de proportionnalité multiplie un coefficient constant.'),
                ],
            );
        }

        if ($rank >= 6) {
            $partOne = 2 + $b % 5;
            $partTwo = 2 + $c % 5;
            $unit = 2 + $a % 6;
            $first = $partOne * $unit;
            $second = $partTwo * $unit;
            $total = $first + $second;
            return GradeSteps::pack(
                "Deux groupes se partagent $total jetons selon le rapport $partOne : $partTwo. Chaque part du rapport représente $unit jetons.",
                [
                    GradeSteps::number('parts', 'Combien de parts égales compose le rapport ?', $partOne + $partTwo,
                        "$partOne + $partTwo = ".($partOne + $partTwo)." parts."),
                    GradeSteps::number('unit', 'Combien de jetons pour une part ?', $unit,
                        "$total ÷ ".($partOne + $partTwo)." = $unit."),
                    GradeSteps::number('first', 'Combien de jetons reçoit le premier groupe ?', $first,
                        "$partOne × $unit = $first.", 2),
                    GradeSteps::choice('method', 'Comment interpréter un rapport ?', 'b', [
                        'a' => 'Chaque groupe reçoit toujours la moitié',
                        'b' => 'Les parts indiquées ont toutes la même taille',
                        'c' => 'Il suffit de soustraire les deux nombres du rapport',
                    ], 'On divise le tout en parts égales avant de les distribuer.'),
                ],
            );
        }

        if ($rank >= 3) {
            $denominator = 2 + $v % 3;
            $unit = 2 + $a % 6;
            $total = $unit * $denominator;
            return GradeSteps::pack(
                "On prépare $total morceaux égaux. Une équipe reçoit 1/$denominator du total et une autre équipe reçoit 2/$denominator. Calcule d'abord la valeur d'une part.",
                [
                    GradeSteps::number('total', 'Combien de morceaux a-t-on au total ?', $total,
                        "L’énoncé annonce $total morceaux."),
                    GradeSteps::number('unit', "Combien de morceaux représentent 1/$denominator ?", $unit,
                        "$total ÷ $denominator = $unit."),
                    GradeSteps::number('double', "Combien de morceaux représentent 2/$denominator ?", 2 * $unit,
                        "Deux parts de $unit morceaux donnent ".(2 * $unit).".", 2),
                    GradeSteps::choice('method', 'Comment trouver une fraction unitaire de la quantité ?', 'a', [
                        'a' => 'Diviser le total par le dénominateur',
                        'b' => 'Multiplier le total par le dénominateur',
                        'c' => 'Soustraire le dénominateur au total',
                    ], 'Le dénominateur indique en combien de parts égales le tout est séparé.'),
                ],
            );
        }

        $groups = 2 + $v % 3;
        $each = 2 + $a % 4;
        $total = $groups * $each;
        return GradeSteps::pack(
            "Des amis forment $groups groupes. Chaque groupe reçoit $each biscuits. Tous les biscuits sont distribués ; on compte ensemble les groupes égaux.",
            [
                GradeSteps::number('groups', 'Combien de groupes y a-t-il ?', $groups,
                    "On forme $groups groupes."),
                GradeSteps::number('each', 'Combien de biscuits dans chaque groupe ?', $each,
                    "Chaque groupe reçoit $each biscuits."),
                GradeSteps::number('total', 'Combien y a-t-il de biscuits distribués ?', $total,
                    "On additionne $each, $groups fois : au total $total biscuits.", 2),
                GradeSteps::choice('method', 'Quelle méthode donne le nombre total ?', 'c', [
                    'a' => 'Retirer un biscuit à chaque groupe',
                    'b' => 'Compter seulement le premier groupe',
                    'c' => 'Additionner les groupes de même taille',
                ], 'La répétition de groupes égaux permet d’obtenir le nombre total.'),
            ],
        );
    }

    private static function equation(int $rank, int $a, int $b, int $c, int $v): array
    {
        if ($rank === 11) {
            $base = 2 + $v % 2;
            $power = 3 + ($a + $v) % 5;
            $square = $base * $base;
            $cube = $square * $base;
            $target = $base ** $power;
            return GradeSteps::pack(
                "Un coffre s’ouvre quand on résout $base^x = $target. Le logarithme en base $base retrouve l’exposant x. Vérifie avec les puissances intermédiaires.",
                [
                    GradeSteps::number('square', "Combien vaut {$base}² ?", $square,
                        "$base × $base = $square."),
                    GradeSteps::number('cube', "Combien vaut {$base}³ ?", $cube,
                        "$square × $base = $cube."),
                    GradeSteps::number('power', "Quel est l’exposant x de $base^x = $target ?", $power,
                        "$base à la puissance $power donne $target.", 2),
                    GradeSteps::choice('method', 'Quelle opération permet de retrouver x ?', 'a', [
                        'a' => 'Le logarithme en base donnée',
                        'b' => 'L’addition des deux membres',
                        'c' => 'Le calcul d’un périmètre',
                    ], 'Le logarithme est l’opération réciproque de l’exponentiation.'),
                ],
            );
        }

        if ($rank === 10) {
            $coefficient = 1 + $a % 4;
            $root = 2 + $v;
            $constant = $coefficient * $root * $root + 6;
            $atZero = $constant;
            $atRoot = 6;
            return GradeSteps::pack(
                "Une fonction décrit l'énergie E(x) = $coefficient x² − ".(2 * $coefficient * $root)." x + $constant. Sa dérivée s’annule à un point d'équilibre où l'énergie est minimale.",
                [
                    GradeSteps::number('zero', 'Quelle est la valeur de E(0) ?', $atZero,
                        "En x = 0, seul le terme constant $constant subsiste."),
                    GradeSteps::number('root', 'Pour quel x la dérivée E′(x) s’annule-t-elle ?', $root,
                        "E′(x) = ".(2 * $coefficient)."x − ".(2 * $coefficient * $root).", donc x = $root."),
                    GradeSteps::number('min', 'Quelle est la valeur minimale E('.$root.') ?', $atRoot,
                        "On remplace x par $root dans E(x), ce qui donne $atRoot.", 2),
                    GradeSteps::choice('method', 'Pourquoi ce point est-il un minimum ?', 'c', [
                        'a' => 'Parce que x est toujours égal à zéro',
                        'b' => 'Parce que le coefficient de x² est négatif',
                        'c' => 'Parce que le coefficient de x² est positif',
                    ], 'La parabole est orientée vers le haut, ce qui donne un minimum au sommet.'),
                ],
            );
        }

        if ($rank === 9) {
            $root1 = 2 + $a % 4;
            $root2 = $root1 + 1 + $v % 3;
            return GradeSteps::pack(
                "Le mécanisme satisfait l’équation (x − $root1)(x − $root2) = 0. Un produit est nul lorsqu’au moins l’un de ses facteurs est nul.",
                [
                    GradeSteps::number('first', 'Quelle valeur annule le premier facteur ?', $root1,
                        "x − $root1 = 0, donc x = $root1."),
                    GradeSteps::number('second', 'Quelle valeur annule le second facteur ?', $root2,
                        "x − $root2 = 0, donc x = $root2."),
                    GradeSteps::number('sum', 'Quelle est la somme des deux racines ?', $root1 + $root2,
                        "$root1 + $root2 = ".($root1 + $root2).".", 2),
                    GradeSteps::choice('method', 'Quelle règle permet de résoudre une équation produit ?', 'b', [
                        'a' => 'Additionner les deux facteurs',
                        'b' => 'Annuler séparément l’un ou l’autre des facteurs',
                        'c' => 'Conserver seulement la plus grande racine',
                    ], 'Si AB = 0, alors A = 0 ou B = 0.'),
                ],
            );
        }

        if ($rank === 8) {
            $root = 3 + ($a + $v) % 7;
            $square = $root * $root;
            return GradeSteps::pack(
                "Une identité remarquable conduit à l’équation x² = $square. On recherche ici uniquement la solution positive et sa vérification.",
                [
                    GradeSteps::number('square', 'Quel nombre apparaît à droite du signe égal ?', $square,
                        "Le second membre vaut $square."),
                    GradeSteps::number('root', 'Quelle est la solution positive de x² = '.$square.' ?', $root,
                        "$root × $root = $square."),
                    GradeSteps::number('check', 'Quel est le carré de la solution positive ?', $square,
                        "{$root}² = $square.", 2),
                    GradeSteps::choice('method', 'Combien de solutions réelles possède x² = '.$square.' ?', 'b', [
                        'a' => 'Une seule solution réelle',
                        'b' => 'Deux solutions opposées',
                        'c' => 'Aucune solution réelle',
                    ], 'Un carré positif non nul est obtenu avec deux nombres opposés.'),
                ],
            );
        }

        if ($rank >= 3) {
            $x = 2 + $v;
            $factor = 2 + $a % 6;
            $offset = 1 + $b % 6;
            $right = $factor * ($x + ($rank >= 7 ? $offset : 0)) + ($rank >= 7 ? 0 : $offset);
            $product = $factor * $x;
            return GradeSteps::pack(
                $rank >= 7
                    ? "Une balance montre l'équation $factor × (x + $offset) = $right. Pour isoler x, commence par supprimer la multiplication, puis la parenthèse."
                    : "Sur une balance, on a $factor × x + $offset = $right. Il faut retrouver la valeur cachée de x en inversant les opérations.",
                [
                    GradeSteps::number('product', "Combien vaut $factor × $x ?", $product,
                        "$factor × $x = $product."),
                    GradeSteps::number('right', 'Quel est le résultat du membre de droite ?', $right,
                        "L'énoncé donne le membre droit : $right."),
                    GradeSteps::number('unknown', 'Quelle valeur de x équilibre la relation ?', $x,
                        $rank >= 7
                            ? "On divise $right par $factor, puis on retire $offset : x = $x."
                            : "On retire $offset à $right, puis on divise par $factor : x = $x.", 2),
                    GradeSteps::choice('method', 'Quel ordre d’opérations isole l’inconnue ?', $rank >= 7 ? 'b' : 'a', [
                        'a' => 'Retirer le terme ajouté, puis diviser',
                        'b' => 'Diviser, puis retirer le terme dans la parenthèse',
                        'c' => 'Multiplier les deux membres sans simplifier',
                    ], 'On défait les opérations dans l’ordre inverse de leur application.'),
                ],
            );
        }

        $known = 2 + $a % 8;
        $unknown = 2 + $b % 7;
        $total = $known + $unknown;
        return GradeSteps::pack(
            "Dans une boîte, il y a déjà $known jetons. On en ajoute un nombre mystérieux pour obtenir $total jetons. Écris l'égalité $known + ? = $total.",
            [
                GradeSteps::number('known', 'Combien de jetons y avait-il au départ ?', $known,
                    "On sait qu’il y avait $known jetons."),
                GradeSteps::number('total', 'Combien de jetons y a-t-il à la fin ?', $total,
                    "L’énoncé indique $total jetons."),
                GradeSteps::number('missing', 'Combien de jetons ont-ils été ajoutés ?', $unknown,
                    "$total − $known = $unknown jetons.", 2),
                GradeSteps::choice('method', 'Comment retrouve-t-on un nombre manquant dans une addition ?', 'a', [
                    'a' => 'On soustrait le nombre connu au total',
                    'b' => 'On ajoute encore le nombre connu',
                    'c' => 'On multiplie le total par deux',
                ], 'Pour défaire une addition, on utilise une soustraction.'),
            ],
        );
    }
}
