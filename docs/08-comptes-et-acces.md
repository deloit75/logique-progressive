# Comptes responsables et profils élèves — première tranche

Cette tranche ajoute des services PHP pour préparer l'authentification, **sans activer d'accès public ni créer de comptes réels**.

## En place

- `App\Persistence\AccountRepository` : création interne d'un compte responsable, identifiant normalisé, vérification de l'email, mot de passe de 12 caractères minimum et hachage Argon2id.
- Création transactionnelle d'un profil enfant rattaché à un responsable actif.
- `guardianCanAccess` : relation SQL explicite, sans accepter le seul identifiant de l'enfant comme preuve de droit.
- `findActiveByLogin` et `verifyPassword` sont réservés au futur fournisseur d'utilisateurs Symfony.
- Le service `LearnerRepository::forGuardian` renvoie uniquement les enfants associés au responsable indiqué.

## Test en lecture seule

```bash
APP_ENV=prod APP_DEBUG=0 php bin/console app:accounts:verify --no-ansi
```

## Test transactionnel annulé

```bash
APP_ENV=prod APP_DEBUG=0 php bin/console app:accounts:verify --transaction-test --no-ansi
```

Ce test crée deux responsables et un enfant factices ; il vérifie qu'un seul responsable peut voir l'enfant, que les mots de passe sont correctement protégés, puis annule intégralement les écritures. Il ne faut pas utiliser des identités réelles pendant cette vérification.

## Reste à implémenter avant tout compte utilisable

1. Intégrer `symfony/security-bundle` et `symfony/security-csrf`, avec un `composer.lock` synchronisé, puis vérifier l'installation sur la VM.
2. Configurer le fournisseur de comptes, l'authentification par formulaire, la session sécurisée, le contrôle anti-CSRF et la limitation des tentatives de connexion.
3. Prévoir un mécanisme d'invitation ou de création contrôlée des parents ; **aucune inscription administrateur publique**.
4. Contrôler chaque action parent/enfant avec l'identité authentifiée et un test d'isolation.
5. Créer une connexion élève, puis rattacher les corrections d'exercices aux profils avec `AttemptRepository`.
6. Définir les règles de conservation et de suppression/export des données personnelles avant usage réel avec des mineurs.
7. N'activer les écrans d'administration qu'avec MFA obligatoire.

Ce backend ne modifie ni les droits MariaDB ni les routes publiques actuelles ; la progression des visiteurs reste provisoire en session.
