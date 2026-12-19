# ScreenGuard Connect V1 — architecture B

Option familiale désactivée par défaut. Bonus du jour uniquement, fuseau Europe/Paris, aucun contrôle LAN, aucun changement des agents. Le parent configure chaque UUID de profil et son plafond (0 interdit, maximum technique 1440). Le jeton de 256 bits est créé par le parent, affiché une fois et stocké haché côté portail. Il sert directement à appairer le connecteur, plutôt qu'un code court séparé. Aucun secret ScreenGuard ne quitte le NAS.

## Préparation (ne pas déployer avant validation CI et pilote)
Sauvegarde MariaDB et vérification des migrations 001–004. Appliquer 005 une fois avec un compte DBA, après avoir vérifié l'absence des trois tables lp_sg_*. Ne pas rejouer en cas d'échec partiel. Donner les droits SELECT/INSERT/UPDATE nécessaires au compte applicatif. Déployer le code après migration ou laisser la fonctionnalité indisponible avant migration. Vérifier la transmission de l'en-tête Authorization par Apache et PHP.
Dans ScreenGuard créer un administrateur technique dédié, changer son mot de passe temporaire, vérifier le fuseau Europe/Paris. Ce compte a des droits administratifs complets : conserver le secret localement.
Dans le portail ouvrir Famille > ScreenGuard, activer, générer un jeton, renseigner les UUID des profils (visibles dans les URL de la WebUI) et plafonds.
Copier connectors/screenguard sur le NAS dans un répertoire indépendant. Vérifier le port interne et le nom DNS du serveur Docker avant de remplir config/config.json à partir de config.example.json. Créer config et data appartenant à UID/GID 10001, mode 700, config.json mode 600. Ne pas enregistrer les secrets dans Git. Lancer docker compose build puis docker compose up -d. Aucun port publié. Ne pas effacer data/transfers.db ni restaurer une version antérieure sans rapprochement préalable. Une seule instance par jeton.
Le bouton élève envoie un POST protégé CSRF et une référence anti-double-clic. Actualiser la page pour voir la confirmation.

## Distinction entre cagnotte et plafond ScreenGuard

Le solde `lp_screen_wallet.balance_minutes` est une **cagnotte cumulée** conservée d'un jour à l'autre, sans expiration. Le parent peut désormais fixer un plafond de cagnotte facultatif : 0 = illimité, ou une valeur élevée pour constituer plusieurs semaines de réserve. Le plafond de **nouvelles minutes gagnées dans la journée** est encore un autre paramètre du barème de l'élève.

Le champ `lp_sg_profile.daily_cap` est un **plafond de transfert quotidien ScreenGuard**, entre 0 et 1440 minutes, indépendant de la cagnotte et des gains du jour. Le plafond quotidien compte les transferts demandés, confirmés ou en cours de rapprochement pour la date locale ; les réservations empêchent le même solde d'être utilisé deux fois. Seuls les transferts confirmés débitent définitivement la cagnotte.

Exemple : une cagnotte de 1200 minutes avec 60 min/jour de transfert autorise vingt journées de 60 minutes même sans aucun nouvel exercice, tant que les demandes sont bien confirmées et que le contrôleur est disponible. Les minutes non transférées restent en cagnotte. Le bonus porté dans ScreenGuard s'applique uniquement à la journée concernée, sans report automatique dans le quota local.

La page parentale du barème affiche côte à côte le solde de cagnotte, son plafond, et la limite ScreenGuard. La page ScreenGuard présente aussi les allocations du jour et le reliquat transférable. Un bonus configurable de classe supérieure relève uniquement du calcul des nouvelles minutes gagnées dans Logique Progressive, pas du quota ScreenGuard.

## Contrat API
POST /api/screenguard/v1/poll avec Bearer du portail et corps {} : heartbeat et liste des transferts dispatched/uncertain, incluant id, profile_id, target_date, minutes, state. POST /api/screenguard/v1/ack avec id, state (confirmed/cancelled/uncertain), remote_id (UUID ScreenGuard si confirmé). Répétition du même acquittement sans double débit. Pas de GET mutatif.
Réservations dans lp_sg_transfer, journal historique existant débité seulement à confirmation. Les dépenses parentales tiennent compte des réservations. Les demandes pending expirées sont annulées sans crédit; les demandes déjà dispatchées ne sont pas annulées aveuglément. Le connecteur écrit durablement avant son unique POST ScreenGuard, puis rapproche par motif LP:id. Une réponse ambiguë interdit tout nouveau POST pour cette référence. Une absence dans la liste des ajustements ne prouve pas l'échec. Ne pas supprimer un profil ScreenGuard ni perdre le journal local pendant un transfert.
En cas de doute, consulter l'historique des deux systèmes. La V1 ne fournit pas encore d'interface de résolution manuelle des opérations incertaines : une intervention technique contrôlée est nécessaire. Les contestations après confirmation sont traitées par le parent dans ScreenGuard.
Désactivation : annule les demandes non distribuées et interdit les nouvelles; le connecteur peut encore rapprocher les anciennes. Rotation/révocation bloquées tant que des opérations sont incertaines. Arrêt du conteneur ne modifie pas ScreenGuard. Ne pas revenir à un code ignorant les réservations tant qu'elles existent.

## Validation attendue
Tests MariaDB jetable et HTTP : famille non activée, isolation, solde, plafond, double clic, concurrent parent/enfant, acquittement dupliqué, coupure avant et après POST, minuit, révocation, profil absent, reconnexion. Pilote avec un profil de test, vérifier le quota et la propagation agents avant activation familiale. Aucun test sur un profil réel sans accord.

Le champ may_send est vrai uniquement lors de la première distribution. Tout retrait ultérieur est limité au rapprochement, même si le journal local a disparu. Une réponse poll perdue avant réception entraîne donc une opération incertaine plutôt qu'un risque de double crédit. Le connecteur ne doit jamais réutiliser une réponse de distribution ni être lancé simultanément en plusieurs exemplaires. Le port interne par défaut du serveur upstream est 8080, à vérifier sur l'installation.
