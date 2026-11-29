# Banque de minutes de loisirs — tranche F

## But

Les énigmes, les étoiles et les badges servent aussi à **engranger des minutes de temps d’écran de loisir**. Chaque responsable familial peut définir un barème **indépendant pour chaque profil élève**, le suspendre et constater les minutes réellement utilisées. Cette réserve **n'active pas** et **ne prolonge pas** directement le contrôle parental technique : c'est un registre, pas une commande de déverrouillage d'appareil.

## Règles paramétrables (valeurs initiales proposées, mais désactivées)

| Champ | Valeur proposée | Sens |
| --- | ---: | --- |
| Attribution activée | non | Le parent doit choisir de l'activer ; jamais d'auto-crédit à l'installation |
| 3 étoiles | 1 min | Gain pour un résultat de 3/5 |
| 4 étoiles | 3 min | Gain pour un résultat de 4/5 |
| 5 étoiles | 5 min | Gain pour un résultat de 5/5 |
| Bonus toutes les N réussites | 4 | Déclenchement à chaque quatrième exercice **pris en compte** avec 4/5 ou 5/5 étoiles, sur le même jour |
| Bonus supplémentaire | 5 min | Ajouté au gain de base, sous réserve des plafonds |
| Plafond de minutes gagnées | 30 min/jour | Arrête les gains à la limite du jour |
| Plafond d'exercices comptabilisés | 6 types/jour | Évite les essais répétés pour engranger artificiellement des crédits |
| Plafond du solde disponible | 240 min | La réserve peut être utilisée progressivement sans remise à zéro quotidienne |
| Révisions de niveaux antérieurs | interdites pour les gains | Les activités restent disponibles, notées et gratifiantes en badges, mais elles ne donnent pas de minutes par défaut |

Les notes **0, 1 et 2** ne rapportent aucune minute. Les autres gains sont plafonnés à 30 min par exercice, le bonus à 60 min, le cumul quotidien à 180 min et le solde de réserve configurable à 1440 min au maximum. Le parent choisit les valeurs exactes dans ces bornes. Le gain ne peut pas diminuer quand la note monte.

**Nombre d'exercices :** un modèle de défi (`template_slug`) ne peut être comptabilisé qu'une seule fois par élève et par date locale (`Europe/Paris`), même si l'on régénère plusieurs variantes ou si le navigateur renvoie le même formulaire. Une note 4 ou 5 est considérée comme une réussite pour la série de bonus. Le compteur de bonus redémarre à zéro chaque jour, **sans pénalité** en cas de jour non travaillé. Un barème « bonus seulement », avec 0 minute de base mais un bonus toutes les N réussites, est permis : les premières réussites comptent alors dans le journal à zéro minute, puis le bonus est versé lorsque le seuil est atteint.

**Exemple :** un barème 3/4/5 étoiles = 1/3/5 min, bonus 5 min tous les 4 exercices réussis. Une suite de quatre défis différents réussis à 5 étoiles rapporte 5 + 5 + 5 + (5 + 5) = 25 min, sauf si un plafond choisi par le parent réduit le quatrième gain. Une tentative supplémentaire du même modèle dans la même journée garde ses étoiles et ses badges, mais ne rapporte pas de minutes supplémentaires.

## Solde et consommation

- `GET /famille/eleves/{id}/minutes` : barème individuel, solde, minutes du jour et journal des 25 derniers mouvements.
- `POST /famille/eleves/{id}/minutes/bareme` : enregistrement parental sous CSRF, sans rétroactivité.
- `POST /famille/eleves/{id}/minutes/utiliser` : le responsable consigne 1 à 240 min de temps de loisir réellement utilisées, avec motif facultatif ; le solde ne peut devenir négatif.
- L'élève connecté voit son **solde** et les gains du jour, mais ne peut pas régler le barème ni débiter ses propres minutes.
- Le parent peut mettre les gains sur pause ; les minutes déjà engrangées restent disponibles. Les responsables d'un même foyer disposent des mêmes droits, les parents d'autres foyers n'ont aucun accès.
- Les récompenses sont affectées à la **tentative vérifiée et enregistrée sur le serveur**. Le modèle, la note, les paramètres signés, le jour et l'auteur parental d'une dépense sont archivés.
- **Aucune durée effective d'utilisation n'est capturée par ce site** et les minutes consommées ne sont pas décomptées automatiquement depuis un appareil.

## Schéma et migration

`database/migrations/003_screen_minutes.sql` crée trois tables nouvelles, sans modifier `lp_attempt` ni supprimer les données existantes :

- `lp_screen_rule` : un barème unique par élève, version actuelle et responsable de la dernière modification.
- `lp_screen_wallet` : balance cumulée, total gagné, total utilisé, avec une contrainte d'équilibre.
- `lp_screen_ledger` : mouvements positifs ou nuls liés à une tentative, et mouvements négatifs enregistrés par un parent. Unicités `(attempt_id)` et `(learner_id, credit_day, template_slug)`.

Le marqueur final dans `lp_schema_migration` est `003_screen_minutes`. Le SQL MariaDB DDL **n'est pas transactionnel** : il faut une sauvegarde exploitable, une vérification `app:db:preflight-screen-minutes` sans écriture et une session DBA distincte du compte applicatif. **Ne pas appliquer ni relancer** la migration en cas de tables partielles. Le code sait fonctionner avant migration : tant que 003 est absente, pas de crédit et les fonctionnalités précédentes continuent.

## Atomicité et confidentialité

À la correction d'une tentative, `AttemptRepository::record()` verrouille déjà `lp_learner`, vérifie le jeton et le score, insère le résultat et met à jour la compétence. `ScreenTimeRepository::creditAttempt()` utilise exactement **la même transaction** pour contrôler les limites du barème, écrire une unique ligne de journal et créditer le solde. Un échec entraîne un `ROLLBACK` de l'ensemble, sans minutes fantômes. Les opérations du parent verrouillent le même profil avant tout changement.

Les routes sont réservées aux comptes ROLE_PARENT, contrôlent le rattachement au foyer et valident un jeton CSRF. Les comptes enfants n'ont aucun accès aux modifications. Les pages sont marquées `private, no-store` et `noindex, nofollow`.

## Tests

- `php tests/screen_minutes_smoke.php` : défauts sûrs, limites, migration et contrôle d'accès.
- `php tests/screen_minutes_integration.php` : exécuté **uniquement** dans la base MariaDB 10.11 jetable du CI, après migrations 001/002 ; applique 003, vérifie l'activation par le parent, la note, le bonus, l'anti-répétition, les plafonds, l'isolement entre familles, le débit et le ROLLBACK sans conserver d'écritures fictives.
- GitHub Actions : préflight avant/après migration, routes Symfony et interdiction des pages de réglages aux visiteurs anonymes et aux élèves.

## Étapes futures

À définir avec les parents avant toute intégration avec ScreenGuard : principe de transfert des minutes au quota effectif, contrôle d'identité de l'agent, journal des transferts, récupération en cas de panne, idempotence, coupure hors réseau, règles horaires indépendantes des minutes gagnées, et validation explicite du parent avant l'ajout de temps sur un appareil. Le site ne doit jamais pouvoir désactiver seul les plages interdites.
