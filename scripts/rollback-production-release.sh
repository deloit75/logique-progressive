#!/usr/bin/env bash
# Retour arrière du CODE uniquement. Ne restaure pas la base MariaDB.
# Usage : sudo bash scripts/rollback-production-release.sh /srv/logique-progressive/releases/<commit>
set -Eeuo pipefail

ROOT=/srv/logique-progressive
RELEASES=$ROOT/releases
CURRENT=$ROOT/current
BACKUPS=/var/backups/logique-progressive
WEB_HOST=logique.deloit.fr

die() { echo "ERREUR : $*" >&2; exit 1; }

if (( EUID != 0 )) || (( $# != 1 )); then
    die "Usage : sudo bash $0 CHEMIN_ABSOLU_RELEASE_PRECEDENTE"
fi
target=$(readlink -f -- "$1")
case "$target" in
    "$RELEASES"/*) : ;;
    *) die "Cible hors du répertoire des releases." ;;
esac
test -f "$target/bin/console" || die "Release cible non valide."
test -f "$target/vendor/autoload.php" || die "Dépendances absentes dans la cible."
test -f "$target/.env.local" || die "Configuration locale absente."
test -L "$CURRENT" || die "current n'est pas un lien symbolique."
for tool in flock apache2ctl systemctl curl; do
    command -v "$tool" >/dev/null || die "Commande manquante : $tool"
done
exec 9>/run/lock/logique-progressive-deploy.lock
flock -n 9 || die "Un déploiement est déjà en cours."

previous=$(readlink -f "$CURRENT")
case "$previous" in
    "$RELEASES"/*) : ;;
    *) die "Release active hors du répertoire attendu." ;;
esac
if [[ "$previous" == "$target" ]]; then
    echo "La release demandée est déjà active : $target"
    exit 0
fi
echo "Actuelle : $previous"
echo "Retour à : $target"
apache2ctl configtest

switch_to() {
    local dest=$1
    local next=$ROOT/.current-rollback-$$
    test ! -e "$next" && test ! -L "$next"
    ln -s "$dest" "$next"
    mv -Tf "$next" "$CURRENT"
}
switched=0
on_exit() {
    local rc=$?
    set +e
    if (( rc != 0 && switched == 1 )); then
        echo "Échec de validation : restauration du lien précédent." >&2
        switch_to "$previous"
        systemctl reload apache2
    fi
    if [[ -L "$ROOT/.current-rollback-$$" ]]; then
        rm -f -- "$ROOT/.current-rollback-$$"
    fi
    exit "$rc"
}
trap on_exit EXIT

switch_to "$target"
switched=1
systemctl reload apache2
systemctl is-active --quiet apache2
status=$(curl --silent --show-error --insecure --max-time 15 \
    --resolve "$WEB_HOST:443:127.0.0.1" -o /dev/null -w '%{http_code}' \
    "https://$WEB_HOST/exercices")
[[ $status == 200 ]] || die "Vérification HTTPS incorrecte : HTTP $status."

install -d -o root -g root -m 700 "$BACKUPS"
stamp=$(date +%Y%m%d-%H%M%S)
printf 'ancien=%s\nrestaure=%s\nbase_sql=inchangée\n' "$previous" "$target" \
    > "$BACKUPS/rollback-code-$stamp.txt"
chmod 600 "$BACKUPS/rollback-code-$stamp.txt"
switched=0
echo "SUCCÈS : current -> $target (la base n'a pas été modifiée)."
