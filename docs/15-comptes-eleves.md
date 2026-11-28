# Tranche D — Connexion autonome des élèves

Un parent authentifié peut créer un identifiant/mot de passe pour un profil enfant déjà rattaché à sa famille. L'enfant se connecte ensuite sur la **même page `/connexion`** que les adultes, mais reçoit seulement le rôle `ROLE_ELEVE` et arrive sur `/eleve`.

## Permissions et isolation

- `GuardianUser` reçoit exclusivement `ROLE_PARENT` ; `StudentUser` reçoit exclusivement `ROLE_ELEVE` et l'identifiant du profil lié.
- Le fournisseur Symfony authentifie les deux types avec les données existantes de `lp_account` ; il exige que les comptes élèves soient actifs et liés à **un seul** `lp_learner`.
- Un élève n'a pas accès à `/famille` : contrôle `ROLE_PARENT` et refus HTTP 403.
- La sélection de profil élève faite par les parents en session n'est **jamais** utilisée pour un enfant connecté. L'identité de son compte est relue depuis `lp_learner.linked_account_id` à chaque requête.
- Le moteur d'exercices reçoit ce profil vérifié. Chaque instance de défi est signée avec son identifiant ; l'évaluation et les étoiles restent calculées côté serveur.
- La relecture des comptes dans le provider invalide un compte élève suspendu. Changer les identifiants depuis le parent ne modifie pas les résultats existants.

## Administration parentale de l'accès

Sur `GET /famille/eleves/{id}`, la section « Connexion autonome » permet :

- Créer un identifiant élève de 3 à 40 caractères, unique dans la base, et un mot de passe de 12 caractères minimum ; aucun email enfant n'est requis.
- Remplacer le mot de passe depuis le parent (identifiant inchangé).
- Suspendre ou réactiver le compte, sans effacer l'historique ni les badges.

Les actions sont toutes en `POST` avec jeton anti-CSRF. Avant lecture et modification, les requêtes SQL vérifient la relation `lp_family_member` / `lp_family_learner` et que le responsable possède un compte actif. Une autre famille ne peut jamais consulter, modifier ou réactiver le compte de l'enfant.

**Il n'existe toujours aucune inscription publique**. Les parents conservent la gestion des enfants ; un élève ne peut pas inviter de responsables.

## Confidentialité

- Pas d'adresse email, téléphone, identité civile obligatoire ni profil public de l'enfant.
- Ne jamais envoyer de mot de passe enfant dans un chat, dans un journal ou par email non protégé.
- Les mots de passe sont stockés sous hachage Argon2id et ne peuvent pas être relus. Le parent saisit un nouveau mot de passe s'il doit le remplacer.
- Les pages privées ont `Cache-Control: private, no-store` et `X-Robots-Tag: noindex, nofollow`.
- La comparaison entre élèves et les classements restent désactivés.

## Parcours à vérifier sur la VM

1. Se connecter comme parent sur `/connexion` et ouvrir un enfant dans `/famille`.
2. Créer un identifiant et un mot de passe, sans réutiliser le mot de passe du parent.
3. Ouvrir une fenêtre de navigation privée et se connecter avec le compte élève sur `/connexion`.
4. Vérifier la redirection vers `/eleve`, les défis et les badges de cet enfant.
5. Vérifier qu'un élève ne peut ouvrir `/famille` ni voir la fiche d'un autre enfant.
6. Depuis le parent, suspendre puis réactiver le compte ; une session d'élève suspendu doit perdre son accès.

## Tests

- `php tests/student_accounts_smoke.php` : séparation des rôles et protections statiques.
- CI MariaDB 10.11 : `php tests/student_accounts_integration.php` vérifie contrôle parental, unicité du profil, isolation, mot de passe, suspension, session et annulation de toutes les écritures.
- CI HTTP : véritable connexion Symfony du compte élève sur une base CI jetable, redirection `/eleve`, refus de `/famille` (403) et accès à ses exercices.

Cette tranche ne modifie aucune table SQL ; elle utilise `lp_account.role = learner` et `lp_learner.linked_account_id` déjà présents dans le schéma 001. Aucune modification des privilèges MariaDB n'est nécessaire.

## Suites

Prévoir un dispositif de connexion simplifié adapté aux enfants, la vérification des email des parents, les fonctions de récupération de compte et d'export/suppression, puis seulement les défis entre camarades volontaires et les badges graphiques.
