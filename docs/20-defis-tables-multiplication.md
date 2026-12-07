# Révisions progressives des tables de multiplication

## Objectif

Ajouter une famille de **11 défis complémentaires**, du CE1 à la terminale, au catalogue existant, sans remplacer les 12 exercices de logique et de mathématiques proposés par niveau. Ces défis reprennent les automatismes des tables, sont corrigés comme les autres exercices, participent à la compétence « calcul », aux badges et à la progression, et peuvent rapporter des minutes selon le barème familial existant.

Chaque modèle possède un identifiant stable \`tables-<niveau>\` et propose des nombres renouvelés. Les questions restent disponibles et évaluées même lorsque les limites de temps sont dépassées.

## Équivalence avec les problèmes de logique

**Dix multiplications forment un seul défi**, donnant droit au même barème maximal de minutes qu'un problème de logique réussi à cinq étoiles. Le moteur ramène les dix réponses à une note sur cinq : 10/10 = 5 étoiles, 8/10 = 4 étoiles, 6/10 = 3 étoiles. Les récompenses partielles suivent le barème familial existant. Les trois paliers ajustent les nombres sans réduire le nombre de calculs.

Les modèles de tables sont passés de la version 1 (quatre calculs) à la version 2 (dix calculs). Le **CM2 passe maintenant en version 3**, car le début de son chronomètre doit être signé et vérifié par le serveur. Les autres niveaux restent en version 2. Les anciens jetons CM2 encore ouverts doivent être renouvelés ; les tentatives et minutes déjà enregistrées sont conservées.

## Progression pédagogique

| Niveau | Tables / nature des questions | Chronomètre |
| --- | --- | --- |
| CE1 | 2, 5, 10 ; produits simples | Aucun |
| CE2 | 2, 3, 4, 5, 10 | Aucun |
| CM1 | Tables de 2 à 9 | Aucun |
| CM2 | Tables de 2 à 12 ; série complète de 10 calculs | **240 s (4 min)** |
| 6e | Produits des tables de 6 à 12 | 180 s |
| 5e | Produits et facteurs manquants de 6 à 12 | 150 s |
| 4e | Produits et facteurs manquants | 120 s |
| 3e | Produits et facteurs manquants | 105 s |
| 2de | Calcul mental et tables révisées | 90 s |
| 1re | Calcul mental et tables révisées | 75 s |
| Tle | Calcul mental et tables révisées | 60 s |

Les défis chronométrés sont **facultatifs** à partir du CM2 et ne sont pas imposés dans le parcours quotidien, y compris au CM2. Les séries libres restent disponibles en CE1, CE2 et CM1, sans aucune contrainte de temps. Les tableaux et leur répétition sont accessibles par le catalogue « Exercices », avec l'onglet du niveau choisi.

## Fonctionnement

- Dix calculs obligatoires par défi, chacun valant un point brut ; conversion proportionnelle sur cinq étoiles. Les problèmes de logique conservent leurs quatre étapes pondérées. Les trois paliers habituels modifient la difficulté des facteurs, pas la longueur de la série.
- À partir de la 5e, les questions comprennent aussi un facteur manquant ou une division inverse, pour vérifier la mémorisation plutôt qu'une multiplication mécanique.
- Le serveur place un horodatage \`start\` **dans les paramètres signés par HMAC** de l'exercice et vérifie l'écoulement de la durée lors du POST. Le compteur JavaScript est purement indicatif et ne décide jamais de la note.
- En cas de dépassement du délai (avec trois secondes de tolérance technique), la précision est toujours corrigée, mais la note est **au maximum de trois étoiles**. La copie sauvegardée contient la durée et l'indicateur de dépassement.
- Sans profil, le défi reste accessible en mode découverte, mais ne rapporte pas de minutes. Avec un élève connecté ou sélectionné, le même calcul de durée et de note s'applique **avant** l'enregistrement de la tentative et le crédit éventuel.
- L'enfant peut refaire un modèle à volonté pour s'entraîner. **Un même modèle ne peut rapporter des minutes qu'une seule fois par élève et par jour**, conformément au dispositif anti-répétition existant. Les révisions sous le niveau scolaire de l'élève ne rémunèrent pas par défaut, sauf autorisation parentale.

## Sécurité, exploitation et tests

Aucune migration MariaDB n'est nécessaire : les défis utilisent les tables existantes de tentatives, compétences et cagnotte. Le nom stable du modèle permet l'audit et la règle anti-répétition. Aucun score ni chronomètre transmis comme champ de formulaire n'est accepté comme autorité.

La CI exécute le test \`multiplication_challenges_smoke.php\`, qui vérifie les 11 niveaux et les modes libres CE1–CM1 / chronométrés CM2–Tle, les dix réponses par défi, les trois paliers, la normalisation sur cinq étoiles et le renouvellement des questions, la signature des jetons et les conséquences d'un temps dépassé. La CI teste aussi un GET HTTP du défi chronométré de 6e.

Le but du chronomètre est d'**entraîner la fluidité du calcul**, pas d'empêcher l'accès à la correction ni de pénaliser une classe entière. Les durées et seuils pourront être ajustés à partir des retours pédagogiques.
