#!/usr/bin/env bash
# Compatibilité avec la commande de déploiement 006 déjà transmise.
# La production utilise /srv/logique-progressive/releases/<commit> ;
# le dépôt /srv/dev ne sert qu'à construire une nouvelle release.
set -Eeuo pipefail
if (( $# != 3 )); then
    echo "Usage : sudo bash $0 HOTE_MARIADB NOM_BDD UTILISATEUR_DBA" >&2
    exit 2
fi
SCRIPT_DIR=$(cd -- "$(dirname -- "$0")" && pwd -P)
exec bash "$SCRIPT_DIR/deploy-production-release.sh" --migration-006 "$1" "$2" "$3"
