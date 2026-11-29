# Tranche C — Profil actif et sauvegarde des exercices

Un parent authentifié sélectionne un enfant depuis `/famille` ou sa fiche. Les exercices sont ensuite joués **pour cet enfant** et non pour la session anonyme. Aucune connexion autonome d'élève n'est encore créée.

## Parcours

1. Depuis la fiche de l'enfant, cliquer sur « Travailler avec … » (POST + CSRF).
2. Le serveur stocke uniquement l'identifiant du profil actif dans la session, après avoir contrôlé la relation de famille en MariaDB.
3. À chaque affichage **et chaque soumission**, cette autorisation est vérifiée de nouveau. Si le parent change de famille ou perd l'accès, la sélection est effacée.
4. Un nouvel exercice est signé avec `learner` (identifiant du profil) et `grade` (niveau scolaire effectif du défi). Le formulaire comporte également un CSRF.
5. À la correction, le jeton doit porter le même profil que la session actuelle. Un ancien formulaire ouvert pour un autre enfant est rejeté et remplacé par un défi neuf.
6. Le serveur recalcule les cinq étoiles, puis `AttemptRepository` insère la tentative et actualise la compétence **dans la même transaction**. Un jeton signé ne compte qu'une fois pour l'enfant.
7. Le catalogue et `/progression` lisent les paliers sauvegardés dans `lp_competency_progress`, et les suggestions utilisent les essais persistants. Les badges de spécialité sont recalculés depuis l'historique.
8. « Arrêter cette session élève » efface uniquement la sélection ; les données permanentes de l'enfant sont conservées.

Sans profil sélectionné, le parcours reste celui du prototype anonyme, avec une progression provisoire dans le navigateur, sans sauvegarde en base.

## Badges scolaires, sans DDL supplémentaire

Le niveau du défi est déduit des niveaux autorisés par le modèle, sans utiliser aveuglément la classe actuelle. Le niveau est inséré dans les paramètres **avant signature** et conservé dans `lp_attempt.parameters_json`. `SchoolBadgeRepository` lit uniquement les défis réussis ayant une valeur `grade` vérifiée, et `SchoolBadgeProgram` applique le barème CM2/6e.

Les anciennes tentatives sans attribut signé `grade` restent valables pour la progression générale et les badges de spécialité, mais ne reçoivent pas de badge scolaire de façon rétroactive.

Les collections CM2 et 6e restent visibles simultanément sur la fiche élève, y compris après un changement de classe. Pour un élève de 6e qui réalise un modèle exclusivement CM2, le badge scolaire correspondant est CM2. Un modèle `CM2–6e` peut attribuer le badge 6e si la classe correspond. Pour des niveaux futurs non couverts par le catalogue, seul le niveau effectivement proposé par le modèle est comptabilisé.

## Données et limites

- Aucun élève ne reçoit un compte ou mot de passe autonome ; le parent reste connecté et supervise le choix du profil.
- Tout profil personnel est privé et exige l'autorisation SQL liée à la famille.
- En cas d'échec MariaDB pendant la correction, le navigateur ne prétend pas avoir sauvegardé le résultat.
- Pas de quota temps d'écran ni de récompense automatique.
- Les futurs comptes enfants autonomes devront avoir leur propre authentification, autorisation et dispositif de consentement adapté.

## Tests

- `php tests/learner_context_smoke.php` : contrôles statiques des routes POST, CSRF, jeton lié à l'élève et requêtes SQL.
- GitHub Actions : job MariaDB 10.11 jetable après migration 002, `php tests/learner_persistence_integration.php` : vérifie que les parents d'autres familles ne peuvent pas sélectionner l'enfant, que le niveau et l'identité sont inclus dans le jeton signé, que trois réussites produisent la progression persistante et le premier badge CM2, qu'aucun badge 6e n'est attribué par erreur, puis annule toutes les tentatives par `ROLLBACK`.
- Le test `app:db:verify-storage --transaction-test` reste utilisable sur la VM ; il annule toutes ses écritures en base.

## Déploiement

Simple mise à jour des fichiers de code et nettoyage du cache Symfony. Pas de modification des privilèges MariaDB et aucune migration SQL. Vérifier la connexion parent, sélectionner un enfant et jouer un exercice : la fiche doit afficher la nouvelle tentative et ses étoiles, y compris après reconnexion.
