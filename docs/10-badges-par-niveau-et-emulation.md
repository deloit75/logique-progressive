# Badges par niveau scolaire et émulation

## Modèle de progression

Une collection est identifiée par **spécialité + niveau scolaire** (ex. `raisonnement/CM2`, `raisonnement/6e`). Elle conserve trois rangs cumulables :

| Rang | Réussites (au moins 4 étoiles) | Jours distincts | Difficulté démontrée |
| --- | ---: | ---: | --- |
| Éclaireur | 3 | 1 | Tout palier |
| Confirmé | 8 | 2 | Au moins 2 réussites aux paliers 2 ou 3 |
| Expert | 15 | 3 | Au moins 3 réussites au palier 3 |

Le rang Expert demande aussi au moins deux modèles différents si la spécialité en propose plusieurs pour le niveau. Il n'est jamais interdit de tenter un niveau supérieur : un badge représente un défi et non une certification scolaire.

Le référentiel scolaire est `CP, CE1, CE2, CM1, CM2, 6e, 5e, 4e, 3e, 2de, 1re, Tle`. Le prototype ne possède actuellement **des modèles que pour CM2 et 6e** ; les autres niveaux sont présentés comme « en préparation », pas comme des récompenses immédiatement gagnables.

Les badges généraux de spécialité déjà prévus restent indépendants des badges par niveau. Les badges d'un niveau restent acquis lorsque l'élève change de classe. Après un rang Expert, le profil pourra proposer des défis du niveau scolaire suivant dans la même spécialité, si des exercices sont disponibles.

## Preuve de réussite et futur raccordement à MariaDB

`App\Achievement\SchoolBadgeProgram` est le moteur déterministe du barème. Il attend des résultats vérifiés comprenant le **niveau de défi au moment de la tentative**, le palier de difficulté et une empreinte de tentative distincte. Un élève actuellement en 6e peut continuer à posséder ses badges de CM2 ; on ne déduit jamais le niveau d'anciens essais à partir de sa classe actuelle.

**À ce stade, le schéma `lp_attempt` n'a pas encore le niveau scolaire figé par tentative.** Il faudra ajouter une migration additive (par exemple `exercise_grade`) et une valeur de niveau dans les paramètres signés, puis valider côté serveur qu'un modèle autorise ce niveau. L'enregistrement de tentatives non taguées restera valable pour les badges généraux, mais ne donnera pas de badges scolaires rétroactifs sur simple supposition. Aucun droit DDL n'est nécessaire pour consulter le catalogue actuel.

La page publique `/badges?niveau=CM2` affiche les règles, sans consulter de donnée d'élève. Le calcul du portefeuille personnel de badges n'est accessible qu'après la mise en place des comptes sécurisés et des contrôles d'accès parent/enfant.

## Émulation entre élèves : proposition soumise aux choix des familles

- Défis collectifs ou entre camarades **au sein de groupes privés**, avec accord du responsable légal et consentement approprié de l'élève.
- Pseudonymes choisis ; aucun nom réel, établissement, adresse, âge précis ou mail affiché aux autres élèves.
- Comparer des défis de niveau et durée comparable, ou bien le nombre de nouveaux badges obtenus **par rapport à son point de départ**, plutôt que la somme brute des étoiles d'élèves de classes différentes.
- Affichage de collections, objectifs collectifs et encouragements positifs ; pas de classement mondial public, de « derniers », de score négatif ni de pénalité pour une période d'absence.
- Participation réversible, visibilité par défaut privée, et suppression/export des données disponibles aux responsables.
- Les badges et défis collectifs ne créditent jamais automatiquement les quotas ScreenGuard ; règles de récompense séparées.

**Ce système social n'est pas activé dans cette étape.** Il nécessite d'abord les comptes, l'isolation des données et la politique de consentement adaptée aux mineurs.

## Tests

`php tests/school_badges_smoke.php` valide l'échelle CP–Tle, l'absence de récompenses sur des niveaux sans exercice, les trois rangs, les paliers difficiles, la séparation entre CM2 et 6e et le conseil de passage au niveau supérieur.
