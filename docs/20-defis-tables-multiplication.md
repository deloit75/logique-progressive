# Révisions progressives des tables de multiplication

## Objectif

Ajouter une famille de **11 défis complémentaires**, du CE1 à la terminale, au catalogue existant, sans remplacer les 12 exercices de logique et de mathématiques proposés par niveau. Ces défis reprennent les automatismes des tables, sont corrigés comme les autres exercices, participent à la compétence « calcul », aux badges et à la progression, et peuvent rapporter des minutes selon le barème familial existant.

Chaque modèle possède un identifiant stable \`tables-<niveau>\` et propose des nombres renouvelés. Les questions restent disponibles et évaluées même lorsque les limites de temps sont dépassées.

## Progression pédagogique

| Niveau | Tables / nature des questions | Chronomètre |
| --- | --- | --- |
| CE1 | 2, 5, 10 ; produits simples | Aucun |
| CE2 | 2, 3, 4, 5, 10 | Aucun |
| CM1 | Tables de 2 à 9 | Aucun |
| CM2 | Tables de 2 à 12 | Aucun |
| 6e | Produits des tables de 6 à 12 | 180 s |
| 5e | Produits et facteurs manquants de 6 à 12 | 150 s |
| 4e | Produits et facteurs manquants | 120 s |
| 3e | Produits et facteurs manquants | 105 s |
| 2de | Calcul mental et tables révisées | 90 s |
| 1re | Calcul mental et tables révisées | 75 s |
| Tle | Calcul mental et tables révisées | 60 s |

Les défis chronométrés sont **facultatifs** et ne sont pas imposés dans le parcours quotidien du collège ou du lycée. Les tableaux et leur répétition sont accessibles par le catalogue « Exercices », avec l'onglet du niveau choisi.

## Fonctionnement

- Quatre calculs par défi, correspondant aux quatre étapes attendues par le moteur de correction, pour un total de cinq étoiles. Les trois paliers habituels modifient le nombre de questions affichées et les coefficients de difficulté.
- À partir de la 5e, les questions comprennent aussi un facteur manquant ou une division inverse, pour vérifier la mémorisation plutôt qu'une multiplication mécanique.
- Le serveur place un horodatage \`start\` **dans les paramètres signés par HMAC** de l'exercice et vérifie l'écoulement de la durée lors du POST. Le compteur JavaScript est purement indicatif et ne décide jamais de la note.
- En cas de dépassement du délai (avec trois secondes de tolérance technique), la précision est toujours corrigée, mais la note est **au maximum de trois étoiles**. La copie sauvegardée contient la durée et l'indicateur de dépassement.
- Sans profil, le défi reste accessible en mode découverte, mais ne rapporte pas de minutes. Avec un élève connecté ou sélectionné, le même calcul de durée et de note s'applique **avant** l'enregistrement de la tentative et le crédit éventuel.
- L'enfant peut refaire un modèle à volonté pour s'entraîner. **Un même modèle ne peut rapporter des minutes qu'une seule fois par élève et par jour**, conformément au dispositif anti-répétition existant. Les révisions sous le niveau scolaire de l'élève ne rémunèrent pas par défaut, sauf autorisation parentale.

## Sécurité, exploitation et tests

Aucune migration MariaDB n'est nécessaire : les défis utilisent les tables existantes de tentatives, compétences et cagnotte. Le nom stable du modèle permet l'audit et la règle anti-répétition. Aucun score ni chronomètre transmis comme champ de formulaire n'est accepté comme autorité.

La CI exécute le test \`multiplication_challenges_smoke.php\`, qui vérifie les 11 niveaux, les réponses, les trois paliers, le renouvellement des questions, la signature des jetons et les conséquences d'un temps dépassé. La CI teste aussi un GET HTTP du défi chronométré de 6e.

Le but du chronomètre est d'**entraîner la fluidité du calcul**, pas d'empêcher l'accès à la correction ni de pénaliser une classe entière. Les durées et seuils pourront être ajustés à partir des retours pédagogiques.
