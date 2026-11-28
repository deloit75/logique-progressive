# Parcours quotidien et suivi pédagogique — tranche E

## Objectifs

Renouveler les situations proposées aux élèves sans ajouter de pression liée à des séries de jours consécutifs, et fournir un bilan utile aux responsables. La fonction est **en lecture seule du côté du parcours** : seule la correction d'un exercice par le moteur déjà existant écrit une tentative.

## Parcours du jour (`GET /parcours`)

- Quatre activités, **une par spécialité** : raisonnement, calcul, données, espace.
- Classe sélectionnée à partir du compte élève ou du profil activé dans la session parent ; pas d'ID d'élève dans la requête.
- L'algorithme privilégie d'abord les exercices déjà réalisés aujourd'hui pour stabiliser la fiche et reconnaître les missions accomplies ; pour les autres, il favorise les situations à revoir, les modèles non pratiqués et les exercices peu répétés récemment.
- Rotation déterministe par classe, jour et identifiant de profil : recharger la page ne change pas arbitrairement la proposition. Les exercices choisis sont nouveaux à certains jours, et il n'y a pas de tâche de fond.
- Une spécialité est marquée **« travaillée »** dès qu'une tentative a été corrigée aujourd'hui, quelle que soit sa note. Une mauvaise note n'empêche pas de terminer une mission, ne supprime pas de badge et sert à orienter une future reprise.
- Un exercice de la même spécialité déjà réalisé aujourd'hui peut prendre la place de celui suggéré au début de la séance : le tableau de bord reconnaît ainsi le travail libre effectué hors du parcours.
- Aucun calendrier de sanction, aucune série quotidienne, aucune compétition, aucun crédit de temps d'écran.
- La durée annoncée reste celle des exercices du catalogue (5 à 10 minutes environ) ; **aucune durée réelle de connexion n'est mesurée** dans cette tranche.

Le mode découverte sans profil affiche quatre propositions de la classe demandée, mais ne revendique pas de suivi permanent ; la page explique clairement cette limite. L'enfant ou le parent peut rester libre de passer par le catalogue général.

## Historique (`GET /historique`)

Le rapport privé d'un profil montre le nombre d'essais au cours des 30 derniers jours, les modèles distincts, les réussites à au moins quatre étoiles, et les 24 dernières tentatives avec date, difficulté et intitulé. Les exercices n'ayant pas atteint quatre étoiles sont suggérés comme occasions de consolidation, sans classement ni étiquetage négatif de l'enfant.

Le catalogue public reste public. Avec un profil sélectionné, chaque carte indique « Nouveau », « Déjà essayé », « Déjà réussi » ou « À consolider » selon l'historique du profil, jamais selon les résultats d'autres enfants.

## Bilan des responsables

La fiche d'un enfant accessible par `/famille/eleves/{id}` inclut désormais : essais sur 7 jours, essais sur 30 jours, nombre de modèles différents sur 30 jours, part des résultats d'au moins quatre étoiles, et bilan par spécialité avec suggestion discrète de diversification ou consolidation. Il ne s'agit pas d'une note scolaire ni d'une mesure directe de compréhension.

Les statistiques sont calculées **à partir des tentatives déjà stockées dans `lp_attempt`** et des paliers dans `lp_competency_progress`. Aucune nouvelle colonne, table, sauvegarde supplémentaire ni permission SQL n'est nécessaire.

## Confidentialité et accès

- `LearningInsightsRepository` n'a aucune route ou endpoint public permettant de fournir un `learnerId` arbitraire.
- Les contrôleurs appellent `ActiveLearnerContext::resolve` pour un parent ou un élève authentifié, qui vérifie les liens de famille ou le compte enfant lié. Le parent ne peut consulter la fiche d'un enfant que via `LearnerRepository::findForGuardian`.
- Les pages `/parcours` et `/historique` envoient `Cache-Control: private, no-store` et `X-Robots-Tag: noindex, nofollow`.
- Le mode invité ne fait **aucune** requête à MariaDB pour des données d'élève.
- Les jours sont déterminés dans le fuseau Europe/Paris. Les bornes des requêtes sont converties en UTC pour les timestamps de `lp_attempt` ; vérifier l'hypothèse UTC si un jour la configuration MariaDB change.
- Aucune télémétrie tierce ni envoi de données personnelles ; aucun nom réel requis.

## Architecture

- `src/Persistence/LearningInsightsRepository.php` : agrégats SQL par modèle/niveau signé, derniers scores, semaines et mois glissants, par spécialité.
- `src/Exercise/DailyPathPlanner.php` : sélection pure, reproductible et non punitive de quatre défis équilibrés.
- `src/Controller/DailyPathController.php` : routes `/parcours` et `/historique` liées à la seule identité autorisée.
- `templates/exercise/daily.html.twig`, `templates/exercise/history.html.twig` et `public/assets/path.css` : UI cohérente avec la charte.
- `FamilyController`, `StudentController` et `ExerciseController` : statistiques et liens.

## Tests

- `tests/daily_path_smoke.php` : douze classes, quatre spécialités, plusieurs journées, déterminisme, rotation, profil, palier et reconnaissance d'un exercice déjà réalisé aujourd'hui.
- `tests/learning_insights_integration.php` : base MariaDB 10.11 jetable après migration 002, isolation entre familles, enregistrement d'une mission, statistiques et reconnaissance de la mission, anti-doublon et `ROLLBACK` des tentatives fictives.
- GitHub Actions : pages publiques `/parcours` et `/historique` sans profil, puis pages authentifiées avec le compte enfant de test, relecture des anciennes routes et du moteur d'exercices.

## Suite

Après quelques semaines d'usage, examiner avec des enseignants le caractère réellement stimulant des variations, les erreurs fréquentes et la clarté des corrections. Une future mesure de durée demandera des précautions de confidentialité et un mécanisme fiable de prise en compte des pauses avant de pouvoir être exploitée pédagogiquement.
