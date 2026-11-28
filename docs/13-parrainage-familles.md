# Parrainage de nouveaux responsables et familles séparées

## Objectif

Un parent authentifié invite un nouvel adulte depuis son espace famille. Lors de l'émission de l'invitation, il choisit :

- **Même famille** (`shared`) : le nouveau compte est créé inactif et attend une seconde approbation par le parrain. Une fois approuvé, les deux parents ont accès aux mêmes profils élèves.
- **Nouvelle famille** (`separate`) : le destinataire crée un compte actif et un foyer indépendant, initialement sans enfant. Aucun profil de la famille du parrain n'est partagé.

Le parrainage n'autorise jamais la création d'un administrateur ni l'inscription libre. Il fonctionne de proche en proche entre adultes déjà responsables.

## Confidentialité et sécurité

- Invitation créée par une session `ROLE_PARENT` uniquement, protégée par CSRF.
- Adresse email invitée figée dans le lien ; le futur utilisateur ne peut pas la remplacer.
- Lien de 256 bits aléatoires, valable sept jours et utilisable une seule fois ; uniquement son hash SHA-256 est stocké dans MariaDB.
- Création de compte par Argon2id ; confirmation du mot de passe ; connexion interdite tant que l'approbation d'une famille partagée manque.
- Le parrain doit approuver explicitement le compte identifié avant de partager l'accès aux enfants. Il doit **vérifier l'identité de son interlocuteur par un canal indépendant**.
- Les ressources familiales sont déterminées par les tables `lp_family_member` et `lp_family_learner`. Les requêtes d'un responsable d'une autre famille ne voient pas les profils.
- Les pages portant un lien d'invitation demandent `noindex`, `no-store` et `Referrer-Policy: no-referrer`.
- Maximum dix nouvelles invitations par parrain et par jour.
- **Envoi par email non activé**. Le parrain copie le lien et le transmet lui-même via un canal privé. Posséder le lien ne prouve pas automatiquement la propriété de l'adresse email : la validation email par un service SMTP sera une étape obligatoire avant un déploiement public à grande échelle.

Les statuts d'invitation sont `pending`, `registered`, `approved`, `revoked`. L'annulation et le traitement de comptes existants seront ajoutés ensuite. Un compte déjà inscrit ne doit pas créer un second compte à partir du même email.

## Migration 002, non destructive

Fichier SQL `apps/web/database/migrations/002_families_invitations.sql`.

La migration ajoute quatre tables : `lp_family`, `lp_family_member`, `lp_family_learner` et `lp_guardian_invitation`. Elle crée une famille par responsable existant et rattache chaque profil élève connu. Elle conserve intégralement les tables historiques et n'efface aucun compte.

**Ne pas lancer ce SQL sur une base peuplée sans la séquence suivante :**

1. Déployer le code de compatibilité sur l'application (avant migration, les écrans existants fonctionnent avec `lp_guardian_learner`, tandis que les invitations restent invisibles).
2. Exécuter `APP_ENV=prod APP_DEBUG=0 php bin/console app:db:preflight-invitations` en lecture seule. La commande refuse les profils orphelins et ceux partagés ambiguës entre plusieurs comptes anciens.
3. Sauvegarder la base via un outil DBA (dump avec structure, données et contraintes) et vérifier que le fichier obtenu est lisible et restaurable.
4. Prévoir une courte pause des créations et modifications de profils pendant la migration.
5. Avec le compte DBA dédié, **pas** avec le compte applicatif limité aux droits DML, appliquer le SQL 002 une fois sur la bonne base.
6. Relancer le preflight : l'état doit passer à « Migration 002 déjà appliquée ».
7. Vérifier la connexion d'un responsable existant, ses profils enfants et les deux scénarios d'invitation.

DDL MariaDB effectue des auto-commits. En cas d'échec à mi-parcours, **arrêter sans relancer** : inspecter les tables existantes et restaurer ou réconcilier à partir de la sauvegarde. La commande preflight signale un état partiellement créé. Les privilèges du compte applicatif ne changent pas.

## Tests automatiques

`php tests/invitations_smoke.php` : audit statique des routes, jetons et protections.

Un job GitHub Actions utilise une **base MariaDB 10.11 éphémère** : il initialise la version 001, crée des responsables fictifs et un enfant, applique la version 002, vérifie la conservation des données, puis simule invitation partagée, approbation, refus par un parent étranger, invitation séparée, anti-rejeu et isolation des profils.

Le script `tests/invitations_integration.php` refuse explicitement de s'exécuter hors de la base CI fictive.

## Fonctionnalités restant à traiter

- Validation de l'adresse email invitée, envoi automatique SMTP, renvoi ou annulation d'invitation.
- Rattachement d'un parent déjà inscrit à une famille et éventuels transferts contrôlés d'enfants entre familles.
- Attribution de droits granulaires pour une famille partagée (lecture seule / écriture) et gestion des séparations familiales.
- Export et suppression des données personnelles et traçabilité des accords.
- Connexion autonome des enfants, puis persistance des exercices et badges personnalisés.
