#!/usr/bin/env bash
# Sauvegarde de la base de production AVANT tout changement de code ou de schéma.
#
# Exécuté par .github/workflows/deploy.yml sur le serveur, avant le rsync :
#   ssh <serveur> "bash -l -s -- <racine_laravel> <dossier_sauvegardes> <nombre_a_garder> <commit>" < deploy/backup-database.sh
# Le script est envoyé depuis le dépôt : il n'a pas besoin d'être déjà présent sur le serveur.
#
# - Les identifiants sont lus dans la configuration Laravel en place (celle du code
#   actuellement en ligne), puis écrits dans un fichier d'options temporaire en 0600 :
#   le mot de passe n'apparaît ni dans la ligne de commande ni dans les journaux.
# - Toute erreur arrête le déploiement : sans sauvegarde valide, pas de migration.
#
# Restauration : voir deploy/README.md, section « Rollback ».
set -euo pipefail
umask 077

ROOT="${1:?racine Laravel manquante}"
BACKUP_DIR="${2:?dossier de sauvegarde manquant}"
KEEP="${3:-10}"
COMMIT="${4:-manual}"

cd "$ROOT"
echo "PHP $(php -r 'echo PHP_VERSION;') ($(command -v php))"
[ -f .env ] || { echo "::error::$ROOT/.env introuvable"; exit 1; }
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

CNF="$(mktemp)"
READER="$(mktemp)"
PART=""
# Nettoyage, y compris d'un dump partiel en cas d'échec.
trap 'rm -f "$CNF" "$READER"; [ -z "$PART" ] || rm -f "$PART"' EXIT

# Lit la connexion par défaut dans la configuration Laravel et écrit le fichier d'options
# MySQL. Dernière ligne de sortie : « <driver> <base> ».
cat > "$READER" <<'PHP'
<?php
[, $root, $cnf] = $argv;
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$c = config('database.connections.'.config('database.default'));
$driver = (string) ($c['driver'] ?? '');

if (in_array($driver, ['mysql', 'mariadb'], true)) {
    // Fichier d'options : valeurs entre guillemets, \ et " échappés.
    $q = fn ($v) => '"'.addcslashes((string) $v, "\\\"").'"';
    $lines = ['[client]', 'user='.$q($c['username'] ?? ''), 'password='.$q($c['password'] ?? '')];
    if (! empty($c['unix_socket'])) {
        $lines[] = 'socket='.$q($c['unix_socket']);
    } else {
        $lines[] = 'host='.$q($c['host'] ?? '127.0.0.1');
        $lines[] = 'port='.(int) ($c['port'] ?? 3306);
    }
    file_put_contents($cnf, implode("\n", $lines)."\n");
}

echo $driver, ' ', (string) ($c['database'] ?? ''), "\n";
PHP
# Un échec de PHP arrête le script (pipefail).
CONNECTION="$(php "$READER" "$ROOT" "$CNF" | tail -n 1)"
read -r DRIVER DATABASE <<< "$CONNECTION"

STAMP="$(date -u +%Y%m%dT%H%M%SZ)"

case "$DRIVER" in
  mysql|mariadb)
    command -v mysqldump >/dev/null || { echo "::error::mysqldump introuvable sur le serveur"; exit 1; }
    FILE="$BACKUP_DIR/nasande-$STAMP-$COMMIT.sql.gz"
    PART="$FILE.part"
    # --defaults-extra-file doit rester la première option.
    # --no-tablespaces : évite le privilège PROCESS, souvent absent en mutualisé.
    DUMP_OPTS=(--defaults-extra-file="$CNF" --quick --no-tablespaces --hex-blob --default-character-set=utf8mb4)
    # MySQL avec GTID : sans cette option, --single-transaction exige le privilège RELOAD
    # et le dump contient des GTID qui gênent la restauration. Inconnue de MariaDB.
    # (Aide lue dans une variable : avec pipefail, « mysqldump --help | grep -q » échoue
    # quand grep s'arrête avant la fin de la sortie.)
    DUMP_HELP="$(mysqldump --help 2>/dev/null || true)"
    case "$DUMP_HELP" in
      *--set-gtid-purged*) DUMP_OPTS+=(--set-gtid-purged=OFF) ;;
    esac
    # --single-transaction : instantané cohérent sans bloquer les écritures (InnoDB).
    # À défaut (privilèges), verrouillage des tables le temps du dump (quelques secondes).
    if ! mysqldump "${DUMP_OPTS[@]}" --single-transaction "$DATABASE" | gzip -6 > "$PART"; then
      echo "::warning::instantané transactionnel refusé : nouvel essai en verrouillant les tables"
      mysqldump "${DUMP_OPTS[@]}" --lock-tables "$DATABASE" | gzip -6 > "$PART"
    fi
    gzip -t "$PART"
    # mysqldump écrit cette ligne en dernier : son absence signale un dump tronqué.
    gzip -dc "$PART" | tail -n 1 | grep -q 'Dump completed' \
      || { echo "::error::dump incomplet"; exit 1; }
    ;;
  sqlite)
    FILE="$BACKUP_DIR/nasande-$STAMP-$COMMIT.sqlite.gz"
    PART="$FILE.part"
    gzip -6 -c "$DATABASE" > "$PART"
    gzip -t "$PART"
    ;;
  *)
    echo "::error::connexion « $DRIVER » non gérée par la sauvegarde"
    exit 1
    ;;
esac

mv "$PART" "$FILE"
PART=""
chmod 600 "$FILE"
echo "Sauvegarde : $FILE ($(du -h "$FILE" | cut -f1))"

# Conservation : les $KEEP sauvegardes les plus récentes.
ls -1t "$BACKUP_DIR"/nasande-*.gz 2>/dev/null | tail -n +"$((KEEP + 1))" | xargs -r rm -f --
echo "Sauvegardes conservées : $(ls -1 "$BACKUP_DIR"/nasande-*.gz | wc -l) (maximum $KEEP)"
