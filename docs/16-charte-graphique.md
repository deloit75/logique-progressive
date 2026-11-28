# Charte graphique — Logique Progressive (version 1)

## Objectif

Créer une identité cohérente et rassurante, plus ludique qu'un simple logiciel de gestion, sans dégrader la lisibilité des exercices ou la sécurité de l'espace familial. La charte est appliquée **à toutes les pages Symfony actuellement présentes** : accueil, catalogue, exercice guidé, ancien défi des cristaux, progression, catalogue des badges, comptes et invitations, famille et élève.

## Palette

| Rôle | Couleur | Valeur |
| --- | --- | --- |
| Bleu nuit, marque et barre de navigation | Bleu marine | `#1E2E5A` |
| Fond profond de la navigation | Bleu nuit foncé | `#142343` |
| Actions positives et progression | Turquoise | `#14B8A6` |
| Métal de récompense / étoiles | Ambre | `#F59E0B` |
| Messages chaleureux et accents | Corail | `#FF6B6B` |
| Fond général | Gris bleuté clair | `#F1F5F9` |
| Surfaces et formulaires | Blanc | `#FFFFFF` |
| Badge d'école primaire (CP–CM2) | Vert | `#10B981` |
| Badge de collège (6e–3e) | Bleu | `#3B82F6` |
| Badge de lycée (2de–Tle) | Violet | `#8B5CF6` |

Les nuances plus sombres des couleurs de cycle dans le CSS assurent un contraste lisible pour les textes et les détails des badges.

## Logo et langage graphique

`public/assets/logique-mark.svg` représente une montée en marches, des points de raisonnement et un fanion doré. Il est utilisé dans la navigation et comme favicon ; aucun logo tiers ni marque déposée n'est utilisé.

Une illustration vectorielle du chemin vers un sommet est intégrée à la page d'accueil. Les boutons sont arrondis, les cartes ont un contour pâle et une ombre légère. Les états de réussite, d'information et d'erreur conservent leurs messages textuels.

Typographie souhaitée : `Poppins` pour les titres et `Inter` pour le texte. Sans fonte téléchargée, des polices système proches les remplacent automatiquement : pas d'appel Google Fonts ni de transmission d'informations sur les enfants à un fournisseur de polices. La feuille de style utilise des points de rupture mobiles, un focus clavier visible et une désactivation des animations lorsque l'utilisateur demande une réduction du mouvement.

## Badges graphiques

Le composant Twig `templates/components/_badge.html.twig` dessine de petites médailles vectorielles (SVG inline pour le pictogramme, CSS pour la médaille, le ruban et les étoiles). Elles sont calculées **à partir des données existantes** : aucun nouveau badge ni attribution n'est créé par cette mise à jour visuelle.

- **Pictogramme** : une pièce de puzzle pour le raisonnement, une grille de calcul pour les problèmes, un histogramme pour les données, une équerre pour la géométrie. Les futures spécialités peuvent ajouter des branches SVG dans ce composant.
- **Couleur** : vert pour le primaire, bleu pour le collège, violet pour le lycée, turquoise pour les badges transversaux de spécialité.
- **Rang** : Éclaireur (1 étoile, métal bronze), Confirmé (2 étoiles, métal argent), Expert (3 étoiles, métal or).
- **État** : médaille saturée et texte « Obtenu ! » si réellement acquise ; médaille atténuée et texte « À conquérir » sinon. La couleur n'est jamais le seul signal.
- **Accessibilité** : description `aria-label` avec spécialité, rang, niveau et état. Les SVG sont décoratifs ; les scores restent visibles sous forme textuelle.

Badges affichés dans `/badges`, `/famille/eleves/{id}` et `/eleve`. Les badges de classes antérieures restent visibles même lorsque l'élève change de classe.

## Source commune

- CSS global versionné : `public/assets/brand.css` ; CSS livré localement, pas de CDN.
- Navigation : `templates/components/_site_header.html.twig` ; elle reste adaptée aux rôles : connexion, espace famille, espace élève et déconnexion POST + CSRF.
- Pied de page : `templates/components/_site_footer.html.twig`.
- Structure par défaut : `templates/base.html.twig` pour les nouvelles pages.
- La feuille de style est appelée avec `?v=20261128` pour déjouer les caches à la première mise en production.

Les vieux blocs `<style>` spécifiques à chaque page sont supprimés pour éviter les divergences et les conflits de couleurs. Aucun contrôleur, droit, table MariaDB, formulaire POST ou règle de progression n'est modifié.

## Validation

`php tests/branding_smoke.php` vérifie la palette, les états visuels, les pictogrammes, les 13 templates et la présence des jetons CSRF sensibles. Le CI lance le linter Twig sur le dossier `templates` complet et vérifie que l'accueil et le catalogue des badges rendent bien leur nouvelle interface.

Les tests existants de comptes parents/enfants, accès interdits, historique et exercices restent obligatoires pour toute évolution de la charte.

## Évolutions envisagées

- Fournir à terme les fontes libres sous licence compatible, hébergées localement, sans dépendance de réseau.
- Ajouter les pictogrammes des futures spécialités au fur et à mesure des nouveaux exercices, plutôt que présenter des activités qui n'existent pas encore.
- Mettre en place des défis collectifs seulement après les règles de consentement et de confidentialité adaptées aux enfants.
