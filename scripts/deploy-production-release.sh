#!/usr/bin/env bash
# Déploiement d'une release Symfony indépendante du dépôt Git.
# Usage : sudo bash scripts/deploy-production-release.sh
#         sudo bash scripts/deploy-production-release.sh --migration-006 HOST DB DBA
# Le répertoire current n'est jamais un lien vers /srv/dev.
set -Eeuo pipefail
umask 022

REPO=/srv/dev/logique-progressive
ROOT=/srv/logique-progressive
RELEASES=$ROOT/releases
CURRENT=$ROOT/current
BACKUPS=/var/backups/logique-progressive
WEB_HOST=logique.deloit.fr
MIGRATION=none
HOST=
DB=
DBA=
STAGING=
NEW_CREATED=0
SWITCHED=0
SQL_STARTED=0
SQL_APPLIED=0
SQL_BACKUP=
TMP_BACKUP=
NEW_RELEASE=
TEMP_LINK=
OLD_RELEASE=

error() { printf 'ERREUR : %s\n' "$*" >&2; exit 1; }
as_dev() { runuser -u logiquedev -- "$@"; }
as_web() { runuser -u www-data -- env APP_ENV=prod APP_DEBUG=0 "$@"; }

switch_release() {
    local target=$1
    local next=$ROOT/.current-next-$$
    test -L "$CURRENT" || return 1
    test ! -e "$next" && test ! -L "$next" || return 1
    ln -s "$target" "$next"
    mv -Tf "$next" "$CURRENT"
}

cleanup() {
    local rc=$?
    set +e
    if (( rc != 0 )); then
        if (( SWITCHED == 1 )) && [[ -n "$OLD_RELEASE" ]]; then
            echo "ÉCHEC APRÈS BASCULE : retour à la release précédente." >&2
            switch_release "$OLD_RELEASE" && apache2ctl configtest && systemctl reload apache2
            echo "Cible actuelle : $(readlink -f "$CURRENT")" >&2
        fi
        if (( SQL_APPLIED == 1 )); then
            echo "La migration 006 a réussi et reste appliquée, même si le code a été restauré." >&2
        fi
        if (( SQL_STARTED == 1 )); then
            echo "ATTENTION : migration SQL 006 potentiellement partielle." >&2
            echo "NE PAS rejouer la migration sans examen du préflight et de MariaDB." >&2
            if [[ -n "$SQL_BACKUP" ]]; then
                echo "Sauvegarde DBA : $SQL_BACKUP" >&2
            fi
        fi
    fi
    if [[ -n "$TMP_BACKUP" && -f "$TMP_BACKUP" ]]; then
        case "$TMP_BACKUP" in
            "$BACKUPS"/.sql006-*) rm -f -- "$TMP_BACKUP" ;;
        esac
    fi
    if [[ -L "$ROOT/.current-next-$" ]]; then
        rm -f -- "$ROOT/.current-next-$"
    fi
    if [[ -n "$STAGING" && -d "$STAGING" ]]; then
        case "$STAGING" in
            "$RELEASES"/.staging-*) rm -rf -- "$STAGING" ;;
        esac
    fi
    if (( rc != 0 && NEW_CREATED == 1 )) && [[ -n "$NEW_RELEASE" ]]; then
        if [[ $(readlink -f "$CURRENT") != "$NEW_RELEASE" ]]; then
            case "$NEW_RELEASE" in
                "$RELEASES"/[0-9a-f]*) rm -rf -- "$NEW_RELEASE" ;;
            esac
        fi
    fi
    exit "$rc"
}
trap cleanup EXIT

if (( EUID != 0 )); then
    error "Ce script doit être exécuté avec sudo."
fi
if (( $# == 0 )); then
    :
elif (( $# == 4 )) && [[ $1 == --migration-006 ]]; then
    MIGRATION=006
    HOST=$2
    DB=$3
    DBA=$4
    if [[ ! $HOST =~ ^[A-Za-z0-9._-]+$ || ! $DB =~ ^[A-Za-z0-9_]+$ ||
          ! $DBA =~ ^[A-Za-z0-9_]+$ ]]; then
        error "Paramètres d'accès MariaDB invalides."
    fi
else
    error "Usage : sudo bash $0 [--migration-006 HOTE_MARIADB NOM_BDD UTILISATEUR_DBA]"
fi

echo '===== 1. CONTRÔLES DE SÉCURITÉ ====='
for bin in git tar composer php runuser apache2ctl systemctl curl flock mktemp; do
    command -v "$bin" >/dev/null || error "Commande manquante : $bin"
done
if [[ $MIGRATION == 006 ]]; then
    for bin in mariadb mariadb-dump gzip; do
        command -v "$bin" >/dev/null || error "Commande manquante : $bin"
    done
fi
install -d -o root -g root -m 755 "$RELEASES"
install -d -o root -g root -m 700 "$BACKUPS"
exec 9>/run/lock/logique-progressive-deploy.lock
flock -n 9 || error "Un autre déploiement est en cours."

test -L "$CURRENT" || error "current n'est pas un lien symbolique."
OLD_RELEASE=$(readlink -f "$CURRENT")
case "$OLD_RELEASE" in
    "$RELEASES"/*) : ;;
    *) error "current ne désigne pas une release sous $RELEASES : $OLD_RELEASE" ;;
esac
test -f "$OLD_RELEASE/bin/console" || error "Ancienne release Symfony invalide."
test -f "$OLD_RELEASE/.env.local" || error "Configuration .env.local absente de l'ancienne release."
test "$(as_dev git -C "$REPO" branch --show-current)" = main || error "Le dépôt n'est pas sur main."
test -z "$(as_dev git -C "$REPO" status --porcelain)" || error "Dépôt Git modifié : arrêt sans écriture sur la production."
echo "Release en service : $OLD_RELEASE"

echo '===== 2. ACTUALISATION DU DÉPÔT GIT ====='
as_dev git -C "$REPO" pull --ff-only origin main
sha=$(as_dev git -C "$REPO" rev-parse --verify HEAD)
NEW_RELEASE=$RELEASES/$sha
echo "Commit à déployer : $sha"

echo '===== 3. PRÉPARATION HORS PRODUCTION ====='
if [[ -d "$NEW_RELEASE" ]]; then
    test -f "$NEW_RELEASE/.release-commit" || error "Release existante non reconnue : $NEW_RELEASE"
    test "$(cat "$NEW_RELEASE/.release-commit")" = "$sha" || error "Marqueur de release incorrect."
    test -f "$NEW_RELEASE/vendor/autoload.php" || error "Dépendances absentes dans la release existante."
    test -f "$NEW_RELEASE/.env.local" || error "Configuration absente dans la release existante."
    echo "Release déjà préparée : $NEW_RELEASE"
else
    STAGING=$(mktemp -d "$RELEASES/.staging-XXXXXXXX")
    chmod 755 "$STAGING"
    as_dev git -C "$REPO" archive --format=tar "$sha:apps/web" | tar -xf - -C "$STAGING"
    test -f "$STAGING/composer.lock" || error "composer.lock manquant dans les sources."
    test -f "$STAGING/bin/console" || error "Application Symfony manquante dans les sources."

    # Construire d'abord les dépendances sans donner à l'utilisateur Git
    # accès aux secrets de production.
    chown -R logiquedev:www-data "$STAGING"
    (
        cd "$STAGING"
        as_dev env APP_ENV=prod APP_DEBUG=0 composer install \
            --no-dev --no-interaction --no-progress --prefer-dist \
            --optimize-autoloader --no-scripts
    )
    test -f "$STAGING/vendor/autoload.php" || error "Composer n'a pas installé vendor/autoload.php."

    # La configuration propre au serveur ne provient jamais du dépôt public.
    for name in .env .env.local .env.prod.local .env.local.php; do
        if [[ -f "$OLD_RELEASE/$name" ]]; then
            cp -p -- "$OLD_RELEASE/$name" "$STAGING/$name"
            chown root:www-data "$STAGING/$name"
            chmod 640 "$STAGING/$name"
        fi
    done
    if [[ ! -f "$STAGING/.env" ]]; then
        touch "$STAGING/.env"
        chown root:www-data "$STAGING/.env"
        chmod 640 "$STAGING/.env"
    fi
    test -f "$STAGING/.env.local" || error "Impossible de recopier .env.local."
    if [[ -f "$OLD_RELEASE/config/secrets/prod/prod.decrypt.private.php" ]]; then
        install -d -m 750 "$STAGING/config/secrets/prod"
        install -o root -g www-data -m 640 \
            "$OLD_RELEASE/config/secrets/prod/prod.decrypt.private.php" \
            "$STAGING/config/secrets/prod/prod.decrypt.private.php"
    fi

    # Conserver les données de sessions, le cas échéant ; ne jamais copier
    # l'ancien cache Symfony dans la nouvelle release.
    if [[ -d "$OLD_RELEASE/var/sessions" ]]; then
        mkdir -p "$STAGING/var"
        cp -a -- "$OLD_RELEASE/var/sessions" "$STAGING/var/sessions"
    fi

    # Les futurs fichiers utilisateurs doivent utiliser un stockage partagé.
    # Refuser une mise en production qui omettrait des fichiers dynamiques.
    for path in public/uploads public/files public/media var/uploads; do
        if [[ -d "$OLD_RELEASE/$path" ]]; then
            if [[ -n $(find "$OLD_RELEASE/$path" -type f -print -quit) ]]; then
                error "Fichiers utilisateurs détectés dans $path : prévoir leur stockage partagé avant de déployer."
            fi
        fi
    done

    # Les répertoires var sont propres à chaque release et accessibles à Apache.
    install -d -m 2770 "$STAGING/var/cache" "$STAGING/var/log"
    chown -R www-data:www-data "$STAGING/var"
    chmod -R u+rwX,g+rwX "$STAGING/var"
    chown -R root:www-data "$STAGING"
    chown -R www-data:www-data "$STAGING/var"
    chmod -R u+rwX,g+rwX "$STAGING/var"
    chmod 755 "$STAGING"
    test ! -e "$NEW_RELEASE" || error "Conflit : release apparue pendant la préparation."
    mv -T "$STAGING" "$NEW_RELEASE"
    STAGING=
    NEW_CREATED=1
    # Le cache compilé de Symfony contient des chemins absolus :
    # il doit être construit à son chemin de release FINAL.
    as_web php "$NEW_RELEASE/bin/console" cache:clear --no-ansi
    as_web php "$NEW_RELEASE/bin/console" lint:twig "$NEW_RELEASE/templates" --no-ansi
    printf '%s\n' "$sha" > "$NEW_RELEASE/.release-commit"
    chown root:www-data "$NEW_RELEASE/.release-commit"
    chmod 644 "$NEW_RELEASE/.release-commit"
    echo "Release préparée et validée sans changer current : $NEW_RELEASE"
fi

candidate=$NEW_RELEASE

echo '===== 4. CONTRÔLE DU SCHÉMA 006 (LECTURE SEULE) ====='
check=$(as_web php "$candidate/bin/console" \
    app:db:preflight-advanced-grade-bonus --no-ansi 2>&1) || {
        printf '%s\n' "$check" >&2
        error "Préflight 006 refusé : aucune migration ni bascule exécutée."
    }
printf '%s\n' "$check"

if [[ $check == *'Migration 006 déjà appliquée'* ]]; then
    echo "Migration 006 présente : aucune écriture SQL."
elif [[ $check == *'Préparation OK'* ]]; then
    [[ $MIGRATION == 006 ]] || error "Migration 006 nécessaire : utiliser le wrapper deploy-006-advanced-grade-bonus.sh."
    echo '===== 5. VÉRIFICATION CIBLE ET SAUVEGARDE DBA ====='
    as_web php -r '
        require $argv[1]."/vendor/autoload.php";
        (new Symfony\Component\Dotenv\Dotenv())->bootEnv($argv[1]."/.env");
        $host=$_SERVER["LOGIQUE_DB_HOST"] ?? $_ENV["LOGIQUE_DB_HOST"] ?? getenv("LOGIQUE_DB_HOST");
        $db=$_SERVER["LOGIQUE_DB_NAME"] ?? $_ENV["LOGIQUE_DB_NAME"] ?? getenv("LOGIQUE_DB_NAME");
        $port=$_SERVER["LOGIQUE_DB_PORT"] ?? $_ENV["LOGIQUE_DB_PORT"] ?? getenv("LOGIQUE_DB_PORT");
        if ($host!==$argv[2] || $db!==$argv[3] || ($port!==false && $port!==null && (string)$port!=="3306")) {
            fwrite(STDERR,"Hôte, port ou base incompatibles avec la configuration Symfony.\n");
            exit(1);
        }
    ' "$candidate" "$HOST" "$DB"
    printf 'Base visée : %s / %s (DBA : %s)\n' "$HOST" "$DB" "$DBA"
    read -r -p 'Confirmer le nom exact de la base : ' confirmation </dev/tty
    [[ $confirmation == "$DB" ]] || error "Confirmation incorrecte, migration annulée."

    stamp=$(date +%Y%m%d-%H%M%S)
    SQL_BACKUP=$BACKUPS/$DB-avant-006-$stamp.sql.gz
    test ! -e "$SQL_BACKUP" || error "Sauvegarde existante, opération interrompue."
    TMP_BACKUP=$(mktemp "$BACKUPS/.sql006-XXXXXXXX.gz")
    # Avec pipefail : toute erreur du dump arrête l'opération.
    mariadb-dump --host="$HOST" --port=3306 --protocol=tcp \
        --user="$DBA" --password --single-transaction --routines \
        --triggers --events --default-character-set=utf8mb4 "$DB" \
        | gzip -c > "$TMP_BACKUP"
    gzip -t "$TMP_BACKUP"
    test "$(stat -c %s "$TMP_BACKUP")" -gt 1024 || error "Sauvegarde anormalement petite."
    mv -T -- "$TMP_BACKUP" "$SQL_BACKUP"
    TMP_BACKUP=
    chmod 600 "$SQL_BACKUP"
    sha256sum "$SQL_BACKUP" > "$SQL_BACKUP.sha256"
    chmod 600 "$SQL_BACKUP.sha256"
    echo "Sauvegarde vérifiée : $SQL_BACKUP"

    echo '===== 6. MIGRATION 006 (UNE SEULE FOIS) ====='
    SQL_STARTED=1
    mariadb --host="$HOST" --port=3306 --protocol=tcp \
        --user="$DBA" --password --default-character-set=utf8mb4 \
        "$DB" < "$candidate/database/migrations/006_advanced_grade_bonus.sql"
    check=$(as_web php "$candidate/bin/console" \
        app:db:preflight-advanced-grade-bonus --no-ansi 2>&1) || {
            printf '%s\n' "$check" >&2
            error "Le préflight après migration a échoué : ne pas basculer le site."
        }
    printf '%s\n' "$check"
    [[ $check == *'Migration 006 déjà appliquée'* ]] || error "Marqueur 006 absent après exécution."
    SQL_STARTED=0
    SQL_APPLIED=1
else
    error "Réponse inattendue du préflight : aucune bascule effectuée."
fi

echo '===== 7. PUBLICATION ET BASCULE ATOMIQUE ====='
test -f "$NEW_RELEASE/bin/console" || error "Release à publier absente."
apache2ctl configtest
if [[ "$NEW_RELEASE" != "$OLD_RELEASE" ]]; then
    switch_release "$NEW_RELEASE"
    SWITCHED=1
fi
systemctl reload apache2
systemctl is-active --quiet apache2
code=$(curl --silent --show-error --insecure --max-time 15 \
    --resolve "$WEB_HOST:443:127.0.0.1" -o /dev/null -w '%{http_code}' \
    "https://$WEB_HOST/exercices") || error "Vérification HTTPS impossible."
[[ $code == 200 ]] || error "Vérification HTTPS incorrecte (HTTP $code)."
echo "HTTPS $WEB_HOST : 200"

# Historique local des bascules : utile au rollback manuel et à l'audit.
stamp=$(date +%Y%m%d-%H%M%S)
record=$BACKUPS/deploiement-$stamp.txt
printf 'ancien=%s\nnouveau=%s\ncommit=%s\nsauvegarde_sql=%s\n' \
    "$OLD_RELEASE" "$NEW_RELEASE" "$sha" "$SQL_BACKUP" > "$record"
chmod 600 "$record"
SWITCHED=0
echo "===== SUCCÈS : current -> $NEW_RELEASE ====="
echo "Rollback code : sudo bash $REPO/scripts/rollback-production-release.sh $OLD_RELEASE"
