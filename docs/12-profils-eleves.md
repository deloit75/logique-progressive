# Tranche B — Gestion des profils enfants dans l'espace famille

L'authentification parent de la tranche A est un prerequis. Cette tranche **ne cree aucun compte enfant autonome** ; elle enregistre uniquement les profils d'eleves rattaches au responsable authentifie.

## Interfaces

- `GET /famille` : liste des enfants du parent connecte et formulaire d'ajout.
- `POST /famille/eleves/ajouter` : cree un profil avec nom d'usage et niveau scolaire.
- `GET /famille/eleves/{id}` : affiche le profil, son historique de tentatives, les competences et les badges de specialite.
- `POST /famille/eleves/{id}/modifier` : modifie le nom d'usage et le niveau scolaire.

Les niveaux reconnus vont du CP a la terminale ; seuls les niveaux CM2 et 6e ont pour le moment des exercices dans le catalogue. Le champ `grade_level` est une indication du niveau scolaire actuel. Il ne valide pas les anciens badges scolaires et ne transforme pas les resultats passes.

## Securite

- Toutes les routes `/famille` imposent `ROLE_PARENT`.
- Les formulaires POST possedent des jetons CSRF, controles cote serveur.
- Le parent vient exclusivement de la session Symfony ; **aucun ID de parent n'est lu dans une URL ou un formulaire**.
- Les requetes de lecture et de mise a jour des enfants sont bornees par la relation `lp_guardian_learner`.
- Acces a un enfant inconnu ou d'une autre famille : reponse HTTP 404, sans fuite d'existence.
- Limite initiale : 20 profils par famille. Les creations sont serializees par un verrou SQL sur le compte parent.
- Pages privees non indexables et `Cache-Control: private, no-store`.
- Pas de suppression dans l'interface tant que les regles d'historique, export et conservation des donnees ne sont pas etablies.

## Verification

Les tests sans base de donnees verifient les routes et les protections du code :

```bash
php tests/family_smoke.php
```

Le test MariaDB existant a ete etendu : il cree deux parents et un enfant dans une transaction, verifie que le second parent ne peut **ni lire ni modifier** l'enfant, puis autorise le premier a modifier son niveau. La transaction est ensuite annulee integralement :

```bash
APP_ENV=prod APP_DEBUG=0 php bin/console app:accounts:verify --transaction-test
```

Les controles GitHub verifient egalement les routes, les templates Twig et l'impossibilite d'acceder a la creation ou consultation d'un eleve sans connexion.

## Prochaine tranche

Associer la pratique des exercices a un profil enfant **selectionne par un parent authentifie**. Ne jamais accepter directement un ID eleve sans verifier le droit d'acces parent. Enregistrer les tentatives en MariaDB avant de mettre a jour les badges individuels et la progression. Ajouter ensuite le niveau scolaire du defi dans les donnees signees et dans une migration SQL additive.

Le calcul des badges graphiques par niveau et la competition entre eleves necessitent encore un affichage adapte et, pour les interactions entre enfants, des autorisations et consentements appropries.
