# Historique pédagogique en MariaDB (étape backend)

Cette étape introduit la couche de persistance **sans exposer de nouveau formulaire public ni de comptes utilisables**.
L'application conserve pour l'instant ses exercices et sa progression provisoire en session.
Le stockage permanent sera relié aux routes seulement après la mise en place de l'authentification Symfony.

## Services

- `App\Persistence\LearnerRepository` : création interne et lecture de profils, liste des enfants associés à un responsable.
- `App\Persistence\AttemptRepository` : vérifie la signature de l'exercice, reconstruit les réponses attendues, calcule les étoiles côté serveur, puis enregistre la tentative et met à jour la compétence dans une transaction.
- La clé d'unicité `(learner_id, token_hash)` et le verrou sur la ligne de l'élève empêchent de compter une instance deux fois, même en cas de requêtes simultanées.
- Les jetons signés ne sont jamais enregistrés en clair, seulement leur empreinte SHA-256.
- Les réponses et corrections sont historisées dans les colonnes JSON prévues par la migration initiale.
- Aucune route HTTP ne permet pour le moment de choisir librement un identifiant d'élève.

## Tests sur la base de l'application

La commande suivante est uniquement en lecture et vérifie que les tables sont accessibles :

```bash
APP_ENV=prod APP_DEBUG=0 php bin/console app:db:verify-storage --no-ansi
```

Un contrôle plus complet utilise une transaction SQL explicitement annulée, sans modifier durablement la base :

```bash
APP_ENV=prod APP_DEBUG=0 php bin/console app:db:verify-storage --transaction-test --no-ansi
```

Ce test crée un profil factice, corrige une instance réelle à cinq étoiles, soumet deux fois le même jeton, contrôle l'historique et la compétence, puis exécute `ROLLBACK` et vérifie la disparition du profil factice. Les tables étant InnoDB, ces écritures sont transactionnelles.

Le compte SQL applicatif n'a besoin que des privilèges `SELECT`, `INSERT`, `UPDATE` et `DELETE`. Ne pas lui redonner les droits de migration.

## Limites de cette étape

- L'inscription et la connexion des responsables et élèves sont **à venir**.
- Aucune donnée des sessions anonymes n'est automatiquement transférée.
- Il n'existe toujours ni cagnotte ni interface d'administration.
- Les données personnelles réelles ne doivent pas être insérées avant l'authentification, les tests d'isolation, les durées de conservation et les mécanismes de suppression/export des données.

## Suite

Installer les composants officiels `symfony/security-bundle` et `symfony/security-csrf`, avec `composer.json` et `composer.lock` maintenus synchronisés. Implémenter les comptes, contrôles d'accès parent/élève et leurs tests avant de brancher l'historique permanent sur l'interface web.
