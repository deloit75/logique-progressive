<?php

declare(strict_types=1);

namespace App\Exercise;

/** Défis de raisonnement : suites, codages mathématiques et déduction. */
final class GradeReasoningChallenges
{
    /** @return array{story:string,table:null,steps:list<array<string,mixed>>} */
    public static function build(int $mode, int $rank, int $a, int $b, int $c, int $d, int $v): array
    {
        return match ($mode) {
            0 => self::sequence($rank, $a, $b, $v),
            1 => self::code($rank, $a, $b, $c, $d, $v),
            default => self::deduction($rank, $a, $b, $c, $v),
        };
    }

    private static function sequence(int $rank, int $a, int $b, int $v): array
    {
        if ($rank >= 10) {
            $start = 2 + ($a % 5);
            $ratio = 2 + ($v % 2);
            $u1 = $start * $ratio;
            $u2 = $u1 * $ratio;
            $u3 = $u2 * $ratio;
            $total = $start + $u1 + $u2 + $u3;

            return GradeSteps::pack(
                "Le laboratoire observe une suite géométrique de premier terme u₀ = $start et de raison $ratio. Chaque terme est le précédent multiplié par $ratio. Reconstitue les termes puis leur somme.",
                [
                    GradeSteps::number('first', 'Combien vaut u₁ ?', $u1,
                        "u₁ = u₀ × $ratio = $start × $ratio = $u1."),
                    GradeSteps::number('second', 'Combien vaut u₂ ?', $u2,
                        "u₂ = u₁ × $ratio = $u1 × $ratio = $u2."),
                    GradeSteps::number('total', 'Combien vaut S = u₀ + u₁ + u₂ + u₃ ?', $total,
                        "u₃ = $u3 ; la somme vaut $start + $u1 + $u2 + $u3 = $total.", 2),
                    GradeSteps::choice('rule', 'Quelle relation définit cette suite ?', 'b', [
                        'a' => 'uₙ₊₁ = uₙ + raison',
                        'b' => 'uₙ₊₁ = uₙ × raison',
                        'c' => 'uₙ₊₁ = uₙ − raison',
                    ], 'Une suite géométrique se construit en multipliant chaque terme par la raison.'),
                ],
            );
        }

        $start = $rank <= 1 ? 2 + $a % 6 : $a + 9;
        $step = $rank === 0 ? 1 + $v % 2
            : ($rank === 1 ? 2 + $v % 3 : 2 + $rank + $v);
        $down = $rank >= 6 && $v % 2 === 1;
        if ($down) {
            $start += 6 * $step;
        }
        $delta = $down ? -$step : $step;
        $second = $start + $delta;
        $third = $second + $delta;
        $fifth = $start + 4 * $delta;
        $direction = $down ? "en retirant $step à chaque fois" : "en ajoutant $step à chaque fois";

        return GradeSteps::pack(
            "Un appareil affiche une suite de nombres : $start ; $second ; $third ; … La règle ne change jamais : on avance $direction. Observe les premiers termes et retrouve les suivants.",
            [
                GradeSteps::number('second', 'Quel est le deuxième nombre de la suite ?', $second,
                    "$start ".($down ? '−' : '+')." $step = $second."),
                GradeSteps::number('fourth', 'Quel est le quatrième nombre ?', $third + $delta,
                    "$third ".($down ? '−' : '+')." $step = ".($third + $delta)."."),
                GradeSteps::number('fifth', 'Quel est le cinquième nombre ?', $fifth,
                    "On applique quatre fois le même écart depuis $start : $fifth.", 2),
                GradeSteps::choice('rule', 'Comment passe-t-on d’un terme au suivant ?', $down ? 'b' : 'a', [
                    'a' => "En ajoutant $step",
                    'b' => "En retirant $step",
                    'c' => 'En multipliant systématiquement par deux',
                ], 'Il faut vérifier la même différence entre tous les termes.'),
            ],
        );
    }

    private static function code(int $rank, int $a, int $b, int $c, int $d, int $v): array
    {
        if ($rank >= 11) {
            $x = 1 + ($v % 2);
            $value = $a * $x ** 3 + $b * $x + $c;
            $derivative = 3 * $a * $x ** 2 + $b;
            $other = 3 * $a * ($x + 1) ** 2 + $b;

            return GradeSteps::pack(
                "Pour décrypter les données d'une expérience, on utilise f(x) = {$a}x³ + {$b}x + $c. Le taux de variation instantané est donné par sa dérivée. Prends x = $x.",
                [
                    GradeSteps::number('value', "Quelle est la valeur de f($x) ?", $value,
                        "f($x) = $a × {$x}³ + $b × $x + $c = $value."),
                    GradeSteps::number('derivative', "Combien vaut f'($x) ?", $derivative,
                        "f'(x) = 3 × $a × x² + $b, soit $derivative pour x = $x."),
                    GradeSteps::number('next', "Combien vaut f'(".($x + 1).") ?", $other,
                        "On remplace x par ".($x + 1)." dans 3 × $a × x² + $b : $other.", 2),
                    GradeSteps::choice('method', 'Quelle est la dérivée de f(x) ?', 'a', [
                        'a' => "3 × {$a}x² + $b",
                        'b' => "{$a}x² + $b",
                        'c' => "3 × {$a}x + $c",
                    ], 'La dérivée de x³ est 3x² ; la dérivée d’une constante est nulle.'),
                ],
            );
        }

        if ($rank === 10) {
            $x = 1 + $v % 3;
            $value = $a * $x ** 2 + $b * $x + $c;
            $derivative = 2 * $a * $x + $b;
            $next = 2 * $a * ($x + 1) + $b;
            return GradeSteps::pack(
                "Une machine calcule f(x) = {$a}x² + {$b}x + $c. Pour comprendre sa croissance, utilise la dérivée et la valeur de la fonction au point $x.",
                [
                    GradeSteps::number('value', "Combien vaut f($x) ?", $value,
                        "$a × {$x}² + $b × $x + $c = $value."),
                    GradeSteps::number('derivative', "Combien vaut f'($x) ?", $derivative,
                        "f'(x) = 2 × $a × x + $b ; au point $x, on obtient $derivative."),
                    GradeSteps::number('next', "Et f'(".($x + 1).") ?", $next,
                        "On calcule 2 × $a × ".($x + 1)." + $b = $next.", 2),
                    GradeSteps::choice('method', 'Quelle dérivée est correcte ?', 'c', [
                        'a' => "{$a}x + $b", 'b' => "{$a}x² + $b", 'c' => "2 × {$a}x + $b",
                    ], 'La dérivée de ax² vaut 2ax.'),
                ],
            );
        }

        if ($rank === 9) {
            $x = 1 + $v % 3;
            $g = $c * $x + $d;
            $fg = $a * $g + $b;
            $f = $a * $x + $b;
            $gf = $c * $f + $d;
            return GradeSteps::pack(
                "Deux machines travaillent l'une après l'autre : f(x) = {$a}x + $b et g(x) = {$c}x + $d. On utilise x = $x. Distingue la composition f(g(x)) de g(f(x)).",
                [
                    GradeSteps::number('g', "Que vaut g($x) ?", $g,
                        "$c × $x + $d = $g."),
                    GradeSteps::number('f', "Que vaut f($x) ?", $f,
                        "$a × $x + $b = $f."),
                    GradeSteps::number('fg', "Combien vaut f(g($x)) ?", $fg,
                        "On calcule d’abord g($x) = $g, puis f($g) = $fg.", 2),
                    GradeSteps::choice('method', 'Quelle opération représente f(g(x)) ?', 'b', [
                        'a' => 'Appliquer f, puis g',
                        'b' => 'Appliquer g, puis f',
                        'c' => 'Additionner f(x) et g(x)',
                    ], "L’écriture f(g(x)) signifie qu’on calcule g(x), puis qu’on applique f au résultat."),
                ],
            );
        }

        if ($rank >= 4) {
            $x = 2 + $v % 3;
            $f2 = $a * 2 + $b;
            $fx = $a * $x + $b;
            $fx1 = $a * ($x + 1) + $b;
            return GradeSteps::pack(
                "Dans un message codé, un nombre x est transformé par la règle f(x) = $a × x + $b. Pour décrypter un symbole, on applique dans l’ordre la multiplication et l’addition.",
                [
                    GradeSteps::number('two', 'Quel est le code du nombre 2 ?', $f2,
                        "$a × 2 + $b = $f2."),
                    GradeSteps::number('current', "Quel est le code du nombre $x ?", $fx,
                        "$a × $x + $b = $fx."),
                    GradeSteps::number('next', 'Quel est le code du nombre '.($x + 1).' ?', $fx1,
                        "$a × ".($x + 1)." + $b = $fx1.", 2),
                    GradeSteps::choice('method', 'Quelle méthode faut-il suivre ?', 'a', [
                        'a' => 'Multiplier x, puis ajouter le nombre fixe',
                        'b' => 'Ajouter les deux nombres, puis multiplier par x',
                        'c' => 'Soustraire le nombre fixe à x',
                    ], 'L’expression ax+b comporte d’abord une multiplication, puis une addition.'),
                ],
            );
        }

        $one = $rank === 0 ? 1 + $a % 5 : $a;
        $two = $rank === 0 ? 2 + $b % 6 : $b;
        $mix = $one + $two;
        $twice = $one * 2;
        $total = $one + $one + $two;
        return GradeSteps::pack(
            "Un code secret utilise deux symboles : ▲ vaut $one et ● vaut $two. Pour lire un message, remplace chaque symbole par son nombre et calcule les additions.",
            [
                GradeSteps::number('mix', 'Que vaut ▲ + ● ?', $mix,
                    "$one + $two = $mix."),
                GradeSteps::number('twice', 'Que vaut ▲ + ▲ ?', $twice,
                    "$one + $one = $twice."),
                GradeSteps::number('total', 'Que vaut ▲ + ▲ + ● ?', $total,
                    "$one + $one + $two = $total.", 2),
                GradeSteps::choice('method', 'Comment décrypter le message ?', 'c', [
                    'a' => 'Compter les lettres du symbole',
                    'b' => 'Toujours multiplier par dix',
                    'c' => 'Remplacer chaque symbole par sa valeur',
                ], 'Un même symbole conserve la même valeur dans tout le message.'),
            ],
        );
    }

    private static function deduction(int $rank, int $a, int $b, int $c, int $v): array
    {
        if ($rank >= 9) {
            $n = 5 + (($a * 3 + $v) % 7);
            if ($rank === 11) {
                $pairs = intdiv($n * ($n - 1), 2);
                $triples = intdiv($n * ($n - 1) * ($n - 2), 6);
                $others = intdiv(($n - 1) * ($n - 2), 2);
                return GradeSteps::pack(
                    "Parmi $n chercheurs, on souhaite former une équipe de trois, sans chef et sans ordre. On compte les groupes différents et non les permutations des mêmes personnes.",
                    [
                        GradeSteps::number('pairs', 'Combien existe-t-il de groupes de deux ?', $pairs,
                            "Le nombre de paires vaut $n × ".($n - 1)." ÷ 2 = $pairs."),
                        GradeSteps::number('others', 'Si un membre est imposé, combien de trios possibles ?', $others,
                            "On choisit deux personnes parmi ".($n - 1)." : $others possibilités."),
                        GradeSteps::number('triples', 'Combien de trios distincts sans ordre ?', $triples,
                            "C($n, 3) = $n × ".($n - 1)." × ".($n - 2)." ÷ 6 = $triples.", 2),
                        GradeSteps::choice('method', 'Pourquoi divise-t-on par 6 ?', 'b', [
                            'a' => 'Il y a six jours dans une semaine',
                            'b' => 'Chaque trio ordonné est compté 3! = 6 fois',
                            'c' => 'On choisit toujours six personnes',
                        ], 'Trois personnes peuvent être énumérées dans six ordres différents.'),
                    ],
                );
            }
            $size = $rank === 9 ? 2 : 3;
            $choices = $n * ($n - 1) * ($size === 2 ? 1 : $n - 2);
            return GradeSteps::pack(
                "Dans une équipe de $n personnes, on attribue $size rôles distincts. Une même personne ne peut recevoir deux rôles et l'ordre compte.",
                [
                    GradeSteps::number('first', 'Combien de personnes peuvent recevoir le premier rôle ?', $n,
                        "Les $n personnes sont possibles."),
                    GradeSteps::number('second', 'Après attribution du premier rôle, combien de choix restent-ils ?', $n - 1,
                        "Il reste ".($n - 1)." personnes."),
                    GradeSteps::number('total', "Combien existe-t-il d'attributions des $size rôles ?", $choices,
                        "On multiplie les choix successifs sans remettre les personnes : $choices.", 2),
                    GradeSteps::choice('method', "Quel principe permet de compter les possibilités ?", 'a', [
                        'a' => 'Le principe multiplicatif',
                        'b' => 'La moyenne arithmétique',
                        'c' => 'La somme des âges',
                    ], 'Les choix successifs se multiplient lorsque les rôles sont différents.'),
                ],
            );
        }

        if ($rank >= 6) {
            $secret = 6 * (2 + ($a + $v) % 8) + 3;
            $other = $secret + 1;
            return GradeSteps::pack(
                "Quatre numéros suspects sont observés : $secret, $other, ".($secret + 2)." et ".($secret + 3).". Le code recherché est impair et multiple de 3. Croise les deux critères avant de conclure.",
                [
                    GradeSteps::number('total', 'Combien de candidats sont proposés ?', 4,
                        'La liste comporte quatre nombres.'),
                    GradeSteps::number('odd', 'Combien de candidats sont impairs ?', 2,
                        "Les nombres impairs sont $secret et ".($secret + 2)."."),
                    GradeSteps::number('secret', 'Quel est le seul code qui respecte les deux critères ?', $secret,
                        "$secret est impair et la somme de ses chiffres est un multiple de 3.", 2),
                    GradeSteps::choice('method', 'Comment justifier le résultat ?', 'c', [
                        'a' => 'Choisir le premier nombre au hasard',
                        'b' => 'Additionner tous les numéros',
                        'c' => 'Éliminer les candidats qui échouent à un critère',
                    ], 'Chaque condition retire les possibilités incompatibles.'),
                ],
            );
        }

        $nameSets = [
            ['Lina', 'Malo', 'Nora'],
            ['Sara', 'Hugo', 'Emma'],
            ['Yanis', 'Léa', 'Tom'],
            ['Inès', 'Adam', 'Zoé'],
        ];
        $names = $nameSets[$a % count($nameSets)];
        $first = $names[$v % 3];
        $middle = $names[($v + 1) % 3];
        $last = $names[($v + 2) % 3];
        $choices = ['a' => $names[0], 'b' => $names[1], 'c' => $names[2]];
        $key = static fn (string $name): string => (string) array_search($name, $choices, true);
        return GradeSteps::pack(
            "Trois explorateurs attendent dans une file : $first se tient devant $middle ; $last se trouve derrière $middle. Chacun a une place différente. Retrouve l'ordre avec les indices.",
            [
                GradeSteps::choice('behind', "Qui est juste derrière $first ?", $key($middle), $choices,
                    "$middle vient après $first dans la file."),
                GradeSteps::choice('last', 'Qui est en dernière position ?', $key($last), $choices,
                    "$last est derrière $middle, lui-même derrière $first."),
                GradeSteps::choice('first', 'Qui est en première position ?', $key($first), $choices,
                    "$first est devant les deux autres.", 2),
                GradeSteps::choice('method', 'Comment résoudre une énigme de classement ?', 'b', [
                    'a' => 'Choisir le prénom le plus court',
                    'b' => 'Combiner les indices de position',
                    'c' => 'Additionner les prénoms',
                ], 'On relie les indications « devant » et « derrière » pour construire un ordre.'),
            ],
        );
    }
}
