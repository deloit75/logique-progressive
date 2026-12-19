#!/usr/bin/env bash
# Déploiement idempotent : migration 006 et cache Symfony.
# Exemple : sudo bash scripts/deploy-006-advanced-grade-bonus.sh HOST BDD ADMIN
# Ne pas conserver d'identifiants ni de secrets de production dans Git.
set -Eeuo pipefail
umask 077

APP=/srv/logique-progressive/current
REPO=/srv/dev/logique-progressive
BACKUP_DIR=/var/backups/logique-progressive
SQL=database/migrations/006_advanced_grade_bonus.sql

if (( EUID != 0 )) || (( $# != 3 )); then
    echo "Usage : sudo bash $0 HOTE_MARIADB NOM_BDD UTILISATEUR_DBA" >&2
    exit 2
fi
HOST=$1
DB=$2
DBA=$3
if [[ ! $HOST =~ ^[A-Za-z0-9._-]+$ || ! $DB =~ ^[A-Za-z0-9_]+$ ||
      ! $DBA =~ ^[A-Za-z0-9_]+$ ]]; then
    echo "Paramètres d'accès à la BDD invalides." >&2
    exit 2
fi

echo '===== 1. PRÉCONDITIONS ====='
test "$(readlink -f "$APP")" = "$REPO/apps/web"
test "$(runuser -u logiquedev -- git -C "$REPO" branch --show-current)" = main
test -z "$(runuser -u logiquedev -- git -C "$REPO" status --porcelain)"
command -v mariadb >/dev/null
command -v mariadb-dump >/dev/null
command -v gzip >/dev/null
command -v runuser >/dev/null

# Vérifier que la cible DBA saisie est exactement la base de l'application.
# Aucune valeur secrète n'est affichée ni transmise en argument.
runuser -u www-data -- env APP_ENV=prod APP_DEBUG=0 php -r '
    require $argv[1]."/vendor/autoload.php";
    (new Symfony\Component\Dotenv\Dotenv())->bootEnv($argv[1]."/.env");
    $host = $_SERVER["LOGIQUE_DB_HOST"] ?? $_ENV["LOGIQUE_DB_HOST"] ?? getenv("LOGIQUE_DB_HOST");
    $name = $_SERVER["LOGIQUE_DB_NAME"] ?? $_ENV["LOGIQUE_DB_NAME"] ?? getenv("LOGIQUE_DB_NAME");
    $port = $_SERVER["LOGIQUE_DB_PORT"] ?? $_ENV["LOGIQUE_DB_PORT"] ?? getenv("LOGIQUE_DB_PORT") ?: "3306";
    if ($host !== $argv[2] || $name !== $argv[3] || (string)$port !== "3306") {
        fwrite(STDERR, "Hôte/port/nom de base incompatibles avec la configuration Symfony.\n");
        exit(1);
    }
' "$APP" "$HOST" "$DB"

echo '===== 2. MISE À JOUR DU CODE ====='
runuser -u logiquedev -- git -C "$REPO" pull --ff-only origin main
test -r "$APP/$SQL"
runuser -u www-data -- env APP_ENV=prod APP_DEBUG=0 \
    php "$APP/bin/console" cache:clear --no-ansi

echo '===== 3. PRÉFLIGHT 006 (LECTURE SEULE) ====='
check=$(runuser -u www-data -- env APP_ENV=prod APP_DEBUG=0 \
    php "$APP/bin/console" app:db:preflight-advanced-grade-bonus --no-ansi 2>&1) || {
        printf '%s\n' "$check" >&2
        echo 'PRÉFLIGHT ÉCHOUÉ : aucune modification SQL tentée.' >&2
        exit 1
    }
printf '%s\n' "$check"

if [[ $check == *'Migration 006 déjà appliquée'* ]]; then
    echo 'La migration 006 est déjà appliquée : aucune nouvelle écriture SQL.'
elif [[ $check == *'Préparation OK'* ]]; then
    echo '===== 4. SAUVEGARDE DBA ====='
    printf 'Base visée : %s / %s (DBA : %s)\n' "$HOST" "$DB" "$DBA"
    echo 'Pour continuer, confirmez exactement le nom de la base.'
    read -r -p 'Nom de la base : ' confirmation </dev/tty
    if [[ $confirmation != "$DB" ]]; then
        echo 'Confirmation incorrecte, migration annulée.' >&2
        exit 1
    fi

    install -d -o root -g root -m 700 "$BACKUP_DIR"
    stamp=$(date +%Y%m%d-%H%M%S)
    backup="$BACKUP_DIR/$DB-avant-006-$stamp.sql.gz"
    if [[ -e "$backup" ]]; then
        echo "Sauvegarde déjà présente : $backup. Opération arrêtée." >&2
        exit 1
    fi
    tmp=$(mktemp "$BACKUP_DIR/.006-XXXXXXXX.sql.gz")
    trap 'rm -f -- "$tmp"' EXIT
    mariadb-dump --host="$HOST" --port=3306 --protocol=tcp \
        --user="$DBA" --password --single-transaction --routines \
        --triggers --events --default-character-set=utf8mb4 "$DB" \
        | gzip -c > "$tmp"
    gzip -t "$tmp"
    test "$(stat -c %s "$tmp")" -gt 1024
    mv -- "$tmp" "$backup"
    trap - EXIT
    echo "Sauvegarde vérifiée : $backup"

    echo '===== 5. APPLICATION UNIQUE DE 006 ====='
    # MariaDB DDL n'est pas transactionnel. Si une erreur survient,
    # ne PAS rejouer le SQL : examiner information_schema et le préflight.
    mariadb --host="$HOST" --port=3306 --protocol=tcp \
        --user="$DBA" --password --default-character-set=utf8mb4 \
        "$DB" < "$APP/$SQL"
else
    echo 'État du schéma inattendu : aucune modification SQL tentée.' >&2
    exit 1
fi

echo '===== 6. VÉRIFICATION FINALE ====='
runuser -u www-data -- env APP_ENV=prod APP_DEBUG=0 \
    php "$APP/bin/console" app:db:preflight-advanced-grade-bonus --no-ansi

apache2ctl configtest
systemctl reload apache2
systemctl is-active --quiet apache2
echo '===== MIGRATION 006 ET DÉPLOIEMENT TERMINÉS ====='
