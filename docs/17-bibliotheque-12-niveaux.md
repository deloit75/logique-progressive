# Bibliothèque 12 niveaux : CP à terminale

## Périmètre livré

La bibliothèque ajoute 144 modèles nouveaux : **12 modèles par classe sur 12 classes**, du CP à Tle. Les huit modèles historiques de CM2 et 6e sont conservés sans changement de leur nom, signature, version ni correction. Au total : 152 modèles indépendants dans le catalogue, et **au moins douze par classe** (18 pour CM2 et 6e grâce aux modèles transversaux préexistants).

Chaque classe propose trois modèles dans chacune des quatre familles : logique et déduction, calcul et problèmes, données et probabilités (à l'école élémentaire : observation/comparaison de collections, sans formaliser le calcul probabiliste), géométrie et repérage.

| Classe | Exemples de compétences travaillées |
| --- | --- |
| CP | suites simples, comptage, additions, ordres, positions, formes, collections |
| CE1 | premières opérations, groupements, écarts, ordre, codages, déplacements |
| CE2 | multiplication et partage, comparaison, premières moyennes, périmètres |
| CM1 | calcul à étapes, fractions unitaires, moyenne, aire, coordonnées |
| CM2 | fractions, problèmes composés, régularités, repérage et volumes |
| 6e | expressions, proportions, équations simples, tableaux, espaces |
| 5e | entiers relatifs, ratios, probabilités simples, translations, aire |
| 4e | parenthèses et équations, fractions, médiane, triangles et cylindres |
| 3e | puissances, équations produit, Pythagore et statistiques |
| 2de | fonctions affines, compositions, dénombrement, équations, vecteurs |
| 1re | dérivées, extremums quadratiques, évolutions successives, variance |
| Tle | suites géométriques, dérivation de polynômes, combinatoire, probabilités conditionnelles, exponentielles, intégrales |

Il s'agit d'une banque de **défis de logique fondés sur des notions mathématiques** et non d'une progression exhaustive ou d'une certification de conformité à tous les attendus d'un programme. Certaines notions du lycée relèvent des enseignements mathématiques suivis (notamment la spécialité) : un futur paramètre « parcours scolaire » distinguera mathématiques générales, complémentaires et expertes si besoin.

Références de cadrage pédagogique :

- Cycle 2, programmes en vigueur depuis 2025 : https://eduscol.education.gouv.fr/4746/ressources-d-accompagnement-du-programme-de-mathematiques-au-cycle-2
- Cycle 3 (CM1, CM2, sixième), programme déployé jusqu'en 2026-2027 : https://eduscol.education.gouv.fr/5712/ressources-d-accompagnement-du-programme-de-mathematiques-au-cycle-3
- Vue d'ensemble des programmes collège : https://www.education.gouv.fr/les-programmes-du-college-470408

## Renouvellement et pédagogie

- Douze scénarios différents par classe : une suite, un code, une enquête, un marché, un partage, une équation, un sondage, des mesures, un hasard / une collection, un trajet, des formes et des cubes/volumes.
- Les mécanismes de chaque scénario évoluent avec l'âge. Par exemple, « suites » va des progressions additives aux suites géométriques, « code » des signes aux dérivées, « formes » du contour au cercle analytique.
- Des paramètres numériques et variantes de situation sont générés avec `random_int` avant chaque tentative. Les solutions restent calculées côté serveur.
- Quatre étapes explicites par exercice : des questions intermédiaires puis une conclusion, avec une explication pour chacune. Le schéma de 5 étoiles et les paliers 1/2/3 restent inchangés.
- Durée cible par défi de **5 à 10 minutes** pour le niveau visé. Il faudra valider cette estimation par des essais réels avec des élèves, surtout au lycée.
- Les badges scolaires restent associés au **niveau du défi signé**, et non à la classe du profil lors de la consultation.
- Les exigences de diversité **déjà appliquées avant l'extension** restent stables pour les anciens badges CM2/6e et les badges généraux. L'ajout de défis n'entraîne donc pas la perte d'une médaille précédemment gagnée. Les nouveaux niveaux exigent la diversité prévue par le barème.

## Parcours

`/exercices?niveau=cp`, `?niveau=ce1`, `?niveau=ce2`, `?niveau=cm1`, `?niveau=cm2`, `?niveau=6e`, `?niveau=5e`, `?niveau=4e`, `?niveau=3e`, `?niveau=2de`, `?niveau=1re`, `?niveau=tle`.

La bibliothèque filtre sur `badge_grades` quand disponible, puis sur l'ancienne étiquette `level` pour les exercices historiques. Avec un profil élève sélectionné, le filtre propose sa classe par défaut ; en découverte anonyme, la 6e apparaît initialement pour garder un catalogue lisible. L'onglet « Tous les niveaux » permet de voir l'ensemble. Le catalogue ne limite jamais l'accès aux classes supérieures : l'élève peut essayer les défis du niveau suivant quand il le souhaite.

Les propositions automatiques cherchent en priorité un exercice peu pratiqué **dans la classe affichée**, et ne renvoient pas arbitrairement un exercice de CP à un lycéen. La progression durable et l'anti-doublon restent ceux du service existant.

Pour éviter de saturer les fiches élèves, seules la classe courante et les classes dans lesquelles l'enfant a **effectivement réalisé** un défi sont affichées dans sa collection personnelle. Les badges des classes antérieures ne sont pas supprimés.

## Architecture

- `GradeChallengeCatalog.php` : 144 métadonnées, classe, groupe, titre, durée, notion et paramètres signés.
- `GradeSteps.php` : étapes de réponse normalisées ; quatre questions et 5 étoiles.
- `GradeReasoningChallenges.php` : suites, codages et enquêtes.
- `GradeCalculChallenges.php` : achats, répartitions et équations.
- `GradeDataChallenges.php` : relevés, moyennes et situations aléatoires.
- `GradeSpaceChallenges.php` : repérage, figures et volumes.
- `ExerciseLibrary.php` : fusionne les nouvelles familles avec les huit modèles historiques.
- `ProgressTracker.php` : référence les quatre spécialités pour les nouveaux slugs.
- `ExerciseController.php` et `templates/exercise/catalog.html.twig` : filtre scolaire, choix de classe, suggestions ciblées.
- `SchoolBadgeRepository.php` : affiche uniquement les collections scolaires utilisées.

**Aucune migration SQL et aucun droit de base supplémentaire** ne sont nécessaires. Les nouveaux modèles sont stockés sous leur slug et leur version dans les tables existantes. Les anciens résultats sont conservés.

## Tests

- `php tests/grade_catalog_smoke.php` : contrôle les 12 classes, 144 modèles, les 4 spécialités et les 3 paliers ; fabrique plusieurs milliers de défis, vérifie les signatures, les variations, les corrections parfaites et les réponses vides.
- `php tests/exercises_smoke.php` et `php tests/progression_smoke.php` : réexécutés pour tous les modèles avec les mêmes garanties de cinq étoiles et de correction.
- `php tests/school_badges_smoke.php` et `php tests/badges_smoke.php` : disponibilité de tous les niveaux, attribution et diversité des modèles.
- `php tests/learner_persistence_integration.php` dans MariaDB éphémère : vérifie la sauvegarde d'un défi ajouté en 6e et son classement en compétence calcul.
- Test HTTP GitHub Actions : pages du CP et de terminale, génération d'un exercice de terminale.

## Suite pédagogique

Recueillir des retours sur le temps réel passé, le taux de réussite et la clarté des corrections, puis enrichir chaque classe avec des scénarios qui ne reposent pas exclusivement sur des calculs. Pour les élèves du lycée, prévoir des variantes à réponse algébrique plus riches et un choix explicite du parcours de mathématiques.
