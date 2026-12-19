# Déploiement de Logique Progressive en production (releases)

## Architecture à préserver

- Dépôt Git de développement : /srv/dev/logique-progressive, branche main, propriétaire Git : logiquedev.
- Application servie par Apache HTTPS : /srv/logique-progressive/current/public.
- **current est toujours un lien symbolique vers /srv/logique-progressive/releases/<commit>**, jamais vers le dépôt de développement.
- Chaque release est issue de l'archive Git de apps/web, avec ses dépendances Composer verrouillées, son propre cache Symfony et sa configuration locale copiée de la release précédente.
- Fichiers .env.local et autres secrets conservés avec accès root:www-data et mode 0640.
- var/cache et var/log sont écrits par www-data. Les anciennes releases ne sont jamais supprimées automatiquement.
- Le serveur utilise Apache avec mod_php : après bascule, systemctl reload apache2 actualise également les processus PHP.

## Déploiement courant (sans nouvelle migration)

~~~bash
sudo bash /srv/dev/logique-progressive/scripts/deploy-production-release.sh
~~~

Le script verrouille les déploiements concurrents, vérifie current, les prérequis, la branche et l'absence de modifications Git, puis synchronise main. Il construit une nouvelle release **hors production**, copie les secrets de la release active et installe Composer en version de production avec logiquedev. Il prépare ensuite le cache Symfony **au chemin final de la release**, vérifie Twig et le schéma, puis bascule current de façon atomique.

Après rechargement d'Apache, une requête HTTPS locale sur /exercices doit retourner 200. En cas d'échec après bascule, le lien current est restauré vers l'ancienne release et Apache est rechargé. Une trace horodatée est écrite dans /var/backups/logique-progressive/deploiement-*.txt.

**Ne jamais faire pointer la production vers /srv/dev/logique-progressive/apps/web.**

## Première activation de la migration 006

La migration 006 ajoute le bonus parental paramétrable des classes supérieures et neutralise les anciens plafonds inopérants de cagnotte. Elle est additive et ne modifie pas les minutes déjà engrangées.

~~~bash
sudo bash /srv/dev/logique-progressive/scripts/deploy-006-advanced-grade-bonus.sh \
  HOTE_MARIADB NOM_BDD UTILISATEUR_DBA
~~~

Ce wrapper utilise le même déploiement par releases, mais autorise la migration 006 **uniquement** après un préflight en lecture seule et une sauvegarde MariaDB contrôlée (gzip, taille, SHA-256). L'hôte et le nom de la base doivent correspondre à la configuration Symfony, et le nom exact de la base doit être confirmé dans le terminal.

**Ordre assuré :** préparer et valider la nouvelle release sans servir son code, contrôler le schéma, vérifier la cible et sauvegarder, appliquer 006 une seule fois, confirmer le schéma, basculer le lien atomiquement, recharger Apache et valider HTTPS. Les anciennes releases restent disponibles.

Si 006 est déjà appliquée, aucune écriture SQL n'est exécutée, et le script peut être relancé sans doubler la migration. En revanche, **si la première exécution de SQL échoue, ne jamais la relancer avant examen** : les DDL MariaDB sont non transactionnelles.

Le script de déploiement sans migration refuse de publier une version nécessitant 006 si le schéma ne l'a pas encore.

## Retour arrière

Le chemin précédent figure dans les logs de déploiement. Pour restaurer le **code** :

~~~bash
sudo bash /srv/dev/logique-progressive/scripts/rollback-production-release.sh \
  /srv/logique-progressive/releases/COMMIT_PRECEDENT
~~~

La commande vérifie la release cible, bascule current, recharge Apache, vérifie HTTPS et rétablit automatiquement la release d'origine si la validation échoue. Elle n'efface rien en base et ne tente pas de défaire la migration 006, dont le schéma additif reste compatible avec l'ancien code.

Les sauvegardes SQL sont stockées sous /var/backups/logique-progressive/ et doivent être conservées. La restauration d'une base est une procédure DBA séparée, à décider en fonction des éventuelles écritures effectuées depuis la migration. Ne jamais restaurer automatiquement une sauvegarde SQL à la suite d'un simple incident de code.

## Interruption et données persistantes

- Une erreur avant la bascule laisse le site servi par current intact.
- Une erreur SQL après un ALTER peut laisser la base partiellement migrée : ne pas la rejouer. Exécuter le préflight en lecture seule et examiner information_schema.
- Les fichiers .env.local, .env.prod.local, .env.local.php et les éventuelles clés privées Symfony sont copiés uniquement de l'ancienne release, et non du dépôt public.
- Les répertoires comportant de vrais fichiers utilisateurs (public/uploads, public/media, public/files, var/uploads) nécessitent un stockage partagé explicite : le script **refuse le déploiement** s'il détecte de telles données au lieu de risquer de les abandonner dans une ancienne release.
- Les anciennes releases ne sont pas purgées automatiquement, afin de garder un point de retour arrière.
