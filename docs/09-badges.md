# Badges successifs par specialite

Un eleve peut obtenir trois badges par specialite, en fonction de **tentatives corrigees et conservees dans MariaDB** :

| Specialite | Exemples de familles |
| --- | --- |
| Logique et deduction | Suites numeriques, enquete des animaux |
| Calcul et problemes | Billets, horaires, partage |
| Lecture de donnees | Bibliotheque |
| Geometrie et reperage | Jardin, robot |

| Rang | Nom | Reussites (au moins 4/5 etoiles) | Jours distincts |
| --- | --- | ---: | ---: |
| 1 | Eclaireur | 3 | 1 |
| 2 | Confirme | 8 | 2 |
| 3 | Expert | 15 | 3 |

Au rang Expert, l'eleve doit avoir reussi sur **deux modeles differents** quand la specialite propose au moins deux modeles. Si la specialite n'en contient qu'un seul, celui-ci suffit.

Les paliers sont cumulatifs. Le systeme ne credite pas de minutes pour les badges. Une tentative est unique selon le jeton signe et l'identifiant de l'eleve ; une simple actualisation de la page ne rapporte rien.

## Calcul et persistance

`App\Achievement\BadgeRepository::forLearner($learnerId)` lit exclusivement les tentatives ayant `stars >= 4`, regroupees par modele et jour. `BadgeProgram` calcule le niveau atteint sans ecrire dans la base. Les badges restent donc derives des tentatives permanentes, **sans nouvelle table SQL ni droits DDL**.

Les badges ne doivent etre demandes que pour l'eleve dont l'identite a ete verifiee dans la couche d'autorisation. Cette couche n'est pas encore publique : la route `/badges` ne montre que les regles et jamais des resultats individuels.

## Verification

`php tests/badges_smoke.php` valide les quatre specialites, les trois rangs, la diversite des modeles et les jours distincts.

`php bin/console app:db:verify-storage --transaction-test` verifie la progression d'un badge avec trois tentatives fictives, puis annule **toutes** les ecritures SQL par ROLLBACK.

## A venir

- Tableau des badges **par eleve authentifie** dans la zone famille.
- Affichage de l'objectif suivant (reussites, jours et variantes manquants).
- Prevention des repetitions excessives et definition d'un referentiel plus etendu des competences.
- Revision des seuils selon essais pedagogiques ; aucun badge n'est une sanction ni une obligation.
