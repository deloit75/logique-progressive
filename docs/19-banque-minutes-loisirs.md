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
| **Bonus par classe d'avance** | **0 min par niveau** | Paramétrable pour chaque élève : X min × écart des classes supérieures |
| Plafond de nouvelles minutes gagnées | 30 min/jour | Limite facultative des nouveaux gains, 0 = illimité |
| Plafond du solde de cagnotte | 0 = illimité | Optionnel, montant élevé possible pour financer de nombreuses journées |
| Révisions de niveaux antérieurs | interdites pour les gains | Les activités restent disponibles, notées et gratifiantes en badges, mais elles ne donnent pas de minutes par défaut |

Les notes **0, 1 et 2** ne rapportent aucune minute. Le parent peut choisir par exemple 180 minutes (3 h) pour un exercice, attribuer un bonus supérieur, et fixer librement un **plafond quotidien de gains facultatif** (`0 = sans plafond`). **Il n'existe aucun plafond du nombre de types de défis rémunérés, et le plafond de la cagnotte est facultatif (0 = illimité)** : l'enfant travaille autant qu'il le souhaite et conserve toutes les minutes acquises, sans expiration. Les valeurs restent seulement bornées par la capacité technique des compteurs SQL (INT signé, environ 2,1 milliards de minutes). Les gains pour 3, 4 et 5 étoiles doivent rester croissants ou égaux.

**Nombre d'exercices :** un modèle de défi (`template_slug`) ne peut être comptabilisé qu'une seule fois par élève et par date locale (`Europe/Paris`), même si l'on régénère plusieurs variantes ou si le navigateur renvoie le même formulaire. Une note 4 ou 5 est considérée comme une réussite pour la série de bonus. Le compteur de bonus redémarre à zéro chaque jour, **sans pénalité** en cas de jour non travaillé. Un barème « bonus seulement », avec 0 minute de base mais un bonus toutes les N réussites, est permis : les premières réussites comptent alors dans le journal à zéro minute, puis le bonus est versé lorsque le seuil est atteint.

**Exemple :** un barème 3/4/5 étoiles = 1/3/5 min, bonus 5 min tous les 4 exercices réussis. Une suite de quatre défis différents réussis à 5 étoiles rapporte 5 + 5 + 5 + (5 + 5) = 25 min, sauf si un plafond choisi par le parent réduit le quatrième gain. Une tentative supplémentaire du même modèle dans la même journée garde ses étoiles et ses badges, mais ne rapporte pas de minutes supplémentaires.

## Deux réserves distinctes : cagnotte et ScreenGuard

La **cagnotte** est un solde conservé dans Logique Progressive sans expiration. Le parent peut choisir un plafond élevé (par exemple 10 000 minutes), ou 0 pour ne fixer aucun plafond. Abaisser ce plafond ne confisque jamais les minutes déjà acquises : cela empêche seulement de créditer de nouvelles minutes tant que le solde est supérieur au nouveau plafond.

Le **plafond des nouveaux gains quotidiens** concerne uniquement les minutes obtenues par les exercices (0 = illimité). Le **plafond de transfert quotidien ScreenGuard** est configuré séparément, pour chaque profil ScreenGuard, dans Famille > ScreenGuard, entre 0 et 1440 minutes par jour (0 = aucun transfert). Ces plafonds ne se confondent pas.

Exemple : cagnotte 1 200 minutes, transfert ScreenGuard limité à 60 minutes par jour. Même sans aucun nouvel exercice, l'enfant peut demander 60 minutes pendant vingt jours, jusqu'à épuisement de sa réserve. Chaque demande réserve les minutes ; seuls les transferts confirmés les débitent. Les bonus ScreenGuard du jour ne se reportent pas automatiquement ; les minutes restées dans la cagnotte sont conservées.

## Bonus pour les classes supérieures

Le parent fixe un **bonus en minutes par classe d'avance**, séparément pour chaque élève. Par défaut : 0 = désactivé. Exemple pour un élève de 6e, avec +3 minutes par classe : défi de 6e = +0, 5e = +3, 4e = +6, 3e = +9. Le gain s'ajoute à celui des étoiles dès trois étoiles, avant application des plafonds des gains et de la cagnotte. Le niveau du défi est déterminé sur le serveur et signé, la classe de l'élève est lue en base. Les niveaux inférieurs ne rapportent jamais ce bonus. Les modifications ne recalculent pas les gains antérieurs.

## Solde et consommation

- `GET /famille/eleves/{id}/minutes` : barème individuel, solde, minutes du jour et journal des 25 derniers mouvements.
- `POST /famille/eleves/{id}/minutes/bareme` : enregistrement parental sous CSRF, sans rétroactivité.
- `POST /famille/eleves/{id}/minutes/utiliser` : le responsable consigne librement les minutes de loisirs utilisées, dans la limite du solde et de la capacité technique, avec motif facultatif ; le solde ne peut devenir négatif.
- L'élève connecté voit son **solde** et les gains du jour, mais ne peut pas régler le barème ni débiter ses propres minutes.
- Le parent peut mettre les gains sur pause ; les minutes déjà engrangées restent disponibles. Les responsables d'un même foyer disposent des mêmes droits, les parents d'autres foyers n'ont aucun accès.
- Les récompenses sont affectées à la **tentative vérifiée et enregistrée sur le serveur**. Le modèle, la note, les paramètres signés, le jour et l'auteur parental d'une dépense sont archivés.
- **Aucune durée effective d'utilisation n'est capturée par ce site** et les minutes consommées ne sont pas décomptées automatiquement depuis un appareil.

## Schéma et migration

`database/migrations/003_screen_minutes.sql` crée trois tables nouvelles, sans modifier `lp_attempt` ni supprimer les données existantes :

- `lp_screen_rule` : un barème unique par élève, version actuelle et responsable de la dernière modification.
- `lp_screen_wallet` : balance cumulée, total gagné, total utilisé, avec une contrainte d'équilibre.
- `lp_screen_ledger` : mouvements positifs ou nuls liés à une tentative, et mouvements négatifs enregistrés par un parent. Unicités `(attempt_id)` et `(learner_id, credit_day, template_slug)`.

Le marqueur initial dans `lp_schema_migration` est `003_screen_minutes`. Le script **`004_unlimited_screen_minutes.sql`**, à appliquer séparément après 003, retire les anciens CHECK de plafonds, élargit les colonnes des règles et du journal vers INT, sans supprimer les gains ni les barèmes existants. Une règle historique active avec plafond quotidien 0 (qui empêchait auparavant de gagner des minutes) est mise en pause par précaution, afin que le nouveau sens « 0 = sans plafond » ne l'active pas involontairement ; le parent peut ensuite la réactiver.

La colonne historique `daily_exercise_cap` reste inopérante. La migration 006 ajoute le bonus parental `advanced_grade_bonus_minutes` (par défaut 0) et remet à zéro les anciennes valeurs de `balance_cap` qui étaient désactivées depuis 004. Après 006, le plafond de cagnotte peut être réglé librement (0 = illimité). Le plafond ScreenGuard reste dans `lp_sg_profile.daily_cap` et ne dépend jamais du plafond de cagnotte.

Le SQL MariaDB DDL **n'est pas transactionnel** : il faut une sauvegarde exploitable, vérifier `app:db:preflight-screen-limits` **sans écriture**, puis utiliser une session DBA distincte du compte applicatif pour exécuter 004. **Ne pas relancer** la migration si un ALTER échoue : examiner les colonnes et contraintes avant toute réparation. Tant que 004 est absente, l'ancienne banque continue de fonctionner avec les anciens plafonds, et le formulaire de modification est temporairement masqué pour éviter une saisie rejetée par le schéma. Après 004, vérifier à nouveau le préflight, puis activer le barème souhaité pour chaque enfant. Pour 006 : faire une nouvelle sauvegarde MariaDB, exécuter le préflight en lecture seule `app:db:preflight-advanced-grade-bonus`, appliquer `006_advanced_grade_bonus.sql` avec le compte DBA, puis refaire le préflight. Le script `scripts/deploy-006-advanced-grade-bonus.sh` orchestre ces opérations **au moyen d'une nouvelle release indépendante**, en conservant `current` sur la release existante jusqu'à la validation finale, contrôle que l'hôte et le nom de base sont ceux de Symfony, demande la confirmation du nom de la base, vérifie le fichier de sauvegarde et saute la migration déjà appliquée. Ne jamais rejouer la migration après un échec partiel. La procédure détaillée de construction, publication atomique et rollback du code est dans `docs/21-deploiement-production-par-releases.md`.

## Atomicité et confidentialité

À la correction d'une tentative, `AttemptRepository::record()` verrouille déjà `lp_learner`, vérifie le jeton et le score, insère le résultat et met à jour la compétence. `ScreenTimeRepository::creditAttempt()` utilise exactement **la même transaction** pour contrôler les limites du barème, écrire une unique ligne de journal et créditer le solde. Un échec entraîne un `ROLLBACK` de l'ensemble, sans minutes fantômes. Les opérations du parent verrouillent le même profil avant tout changement.

Les routes sont réservées aux comptes ROLE_PARENT, contrôlent le rattachement au foyer et valident un jeton CSRF. Les comptes enfants n'ont aucun accès aux modifications. Les pages sont marquées `private, no-store` et `noindex, nofollow`.

## Tests

- `php tests/screen_minutes_smoke.php` : défauts sûrs, limites, migration et contrôle d'accès.
- `php tests/screen_minutes_integration.php` : exécuté **uniquement** dans la base MariaDB 10.11 jetable du CI, après migrations 001/002 ; applique 003 puis 004, vérifie l'activation par le parent, les bonus élevés, une récompense de 180 minutes, une journée gagnant plus de 3 h, l'absence de plafonds, l'anti-répétition, l'isolement entre familles, le débit et le ROLLBACK sans conserver d'écritures fictives.
- GitHub Actions : préflight avant/après migration, routes Symfony et interdiction des pages de réglages aux visiteurs anonymes et aux élèves.

## Étapes futures

À définir avec les parents avant toute intégration avec ScreenGuard : principe de transfert des minutes au quota effectif, contrôle d'identité de l'agent, journal des transferts, récupération en cas de panne, idempotence, coupure hors réseau, règles horaires indépendantes des minutes gagnées, et validation explicite du parent avant l'ajout de temps sur un appareil. Le site ne doit jamais pouvoir désactiver seul les plages interdites.
