# Tranche A — Connexion securisee des responsables

La zone `/famille` s'appuie sur le **SecurityBundle officiel de Symfony 7.4**. Pas de compte administrateur public, pas de formulaire d'inscription et pas de creation de profil enfant dans cette tranche.

## Fonctions livrees

- `/connexion` : connexion parent par **identifiant ou email** et mot de passe ; erreur volontairement generique.
- `/famille` : vue privee des seuls profils enfants rattaches au compte connecte.
- `/deconnexion` : uniquement en POST avec jeton anti-CSRF valide.
- Authentification via `GuardianUserProvider` et `lp_account` (role `guardian`, compte actif uniquement).
- Session native de Symfony avec cookie HttpOnly, SameSite=Lax et Secure automatique sur HTTPS.
- Limitation du nombre de tentatives de connexion (5 tentatives / 15 minutes).
- La relecture du compte en base invalide la session si le compte a ete desactive.
- Espace `/administration` reserve a `ROLE_ADMIN` : aucun compte admin ni interface admin n'est expose.

## Dependances

Les versions de `symfony/security-bundle`, `symfony/security-csrf` et `symfony/rate-limiter` sont declarees dans `composer.json` et verrouillees dans `composer.lock`. Les fichiers sont generes dans le depot public sans secrets. Une commande `composer install` doit installer ces dependances sur la VM avant l'actualisation du cache.

## Installation du code sur un serveur existant

Depuis le repertoire de l'application (chemins generiques seulement) :

```bash
git pull --ff-only
cd apps/web
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts
php bin/console lint:yaml config/packages/security.yaml config/packages/framework.yaml
php tests/security_smoke.php
APP_ENV=prod APP_DEBUG=0 php bin/console cache:clear
APP_ENV=prod APP_DEBUG=0 php bin/console debug:router app_login
APP_ENV=prod APP_DEBUG=0 php bin/console debug:router app_family
```

La phase de deploiement doit se terminer par la verification du routage et des reponses HTTPS : redirection de `/famille` vers `/connexion` pour un visiteur anonyme, formulaire fonctionnel, refus des mots de passe incorrects et redirection vers `/famille` apres authentification.

## Verifier les comptes sur MariaDB (toutes les ecritures sont annulees)

```bash
APP_ENV=prod APP_DEBUG=0 php bin/console app:accounts:verify --transaction-test
```

Cette commande teste Argon2id, la recherche par identifiant et email, la suspension d'un compte, l'association des enfants et l'isolation des responsables. Toutes les ecritures fictives sont annulees par ROLLBACK.

## Creer le premier responsable

Se connecter au terminal de la VM avec l'operateur habilite, puis executer dans `apps/web` :

```bash
APP_ENV=prod APP_DEBUG=0 php bin/console app:accounts:create-guardian
```

La commande demande **identifiant**, **adresse email**, **mot de passe masque** et confirmation. Pas de mot de passe en argument, dans les historiques shell, ni dans un fichier versionne. L'operateur doit etre autorise a gerer l'adresse email saisie. Le mot de passe est hache avec Argon2id et l'inscription publique reste fermee.

## Limites de securite a traiter ensuite

- Les enfants n'ont pas encore de compte autonome.
- Le parent peut consulter la liste des enfants relies, mais pas encore en creer depuis l'interface.
- Pas encore de recuperation de mot de passe par email, ni de validation d'adresse.
- Aucun exercice n'est encore lie a une identite authentifiee ; la progression de session reste provisoire.
- Avant un usage avec de vrais enfants : finaliser la politique de donnees personnelles, la suppression/export, la supervision des autorisations et les sauvegardes applicatives.
- Une interface administrateur ne sera publiee qu'avec MFA obligatoire.

Une authentification active ne signifie pas que les comptes et les donnees des enfants sont prets pour une exposition generale. Les acces publics doivent rester controles pendant les prochaines tranches.
