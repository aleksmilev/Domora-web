#!/usr/bin/env bash
# Start Domora local development server.
# Usage: ./bin/dev-start.sh [host] [port]
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

HOST="${1:-127.0.0.1}"
PORT="${2:-8000}"
DB_CONTAINER="domora-db"
DB_PORT=3307
PHP_IMAGE="domora-php:8.3"

echo "==> Domora dev server"
echo "    root: $ROOT"
echo "    url:  http://${HOST}:${PORT}/_health"

# --- config ---
if [[ ! -f config/config.local.php ]]; then
  echo "==> Creating config/config.local.php from example"
  cp config/config.local.example.php config/config.local.php
  KEY="$(php -r 'echo base64_encode(random_bytes(32));')"
  # Fill app_key and point DB at the local Docker MariaDB defaults.
  php -r '
    $path = "config/config.local.php";
    $src = file_get_contents($path);
    $key = $argv[1];
    $src = preg_replace("/'\''app_key'\'' => '\'''\''/", "'\''app_key'\'' => '\''{$key}'\''", $src, 1);
    $src = preg_replace("/'\''host'\'' => '\''localhost'\''/", "'\''host'\'' => '\''127.0.0.1'\''", $src);
    $src = preg_replace("/'\''port'\'' => 3306/", "'\''port'\'' => 3307", $src);
    $src = preg_replace("/'\''pass'\'' => '\''change-me'\''/", "'\''pass'\'' => '\''domora'\''", $src);
    file_put_contents($path, $src);
  ' "$KEY"
  echo "    wrote app_key and local DB settings (127.0.0.1:${DB_PORT})"
fi

# --- storage / uploads ---
echo "==> Ensuring storage directories"
if php -r 'exit(function_exists("mb_internal_encoding") ? 0 : 1);' 2>/dev/null; then
  php bin/install-dirs.php
else
  docker run --rm -v "$ROOT:/app" -w /app php:8.3-cli php bin/install-dirs.php
fi

# --- MariaDB ---
if ! command -v docker >/dev/null 2>&1; then
  echo "WARNING: docker not found; skipping MariaDB. Integration tests and DB features need it."
else
  if docker ps -a --format '{{.Names}}' | grep -qx "$DB_CONTAINER"; then
    if ! docker ps --format '{{.Names}}' | grep -qx "$DB_CONTAINER"; then
      echo "==> Starting existing MariaDB container ($DB_CONTAINER)"
      docker start "$DB_CONTAINER" >/dev/null
    else
      echo "==> MariaDB already running ($DB_CONTAINER)"
    fi
  else
    echo "==> Creating MariaDB 10.11 on host port ${DB_PORT}"
    docker run -d --name "$DB_CONTAINER" \
      -e MARIADB_ROOT_PASSWORD=domora_root \
      -e MARIADB_DATABASE=domora \
      -e MARIADB_USER=domora \
      -e MARIADB_PASSWORD=domora \
      -p "${DB_PORT}:3306" \
      mariadb:10.11 >/dev/null
  fi

  echo "==> Waiting for MariaDB"
  for _ in $(seq 1 40); do
    if docker exec "$DB_CONTAINER" mariadb-admin ping -uroot -pdomora_root --silent 2>/dev/null; then
      break
    fi
    sleep 0.5
  done
  docker exec "$DB_CONTAINER" mariadb -uroot -pdomora_root -e "
CREATE DATABASE IF NOT EXISTS domora CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;
CREATE DATABASE IF NOT EXISTS domora_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;
GRANT ALL PRIVILEGES ON domora.* TO 'domora'@'%';
GRANT ALL PRIVILEGES ON domora_test.* TO 'domora'@'%';
FLUSH PRIVILEGES;
" >/dev/null
fi

# --- PHP server ---
use_docker_php=0
if ! command -v php >/dev/null 2>&1; then
  use_docker_php=1
elif ! php -r 'exit(function_exists("mb_internal_encoding") && extension_loaded("pdo_mysql") ? 0 : 1);' 2>/dev/null; then
  echo "==> Host PHP missing mbstring and/or pdo_mysql — using Docker image ${PHP_IMAGE}"
  use_docker_php=1
fi

if [[ "$use_docker_php" -eq 1 ]]; then
  if ! docker image inspect "$PHP_IMAGE" >/dev/null 2>&1; then
    echo "==> Building ${PHP_IMAGE} (php:8.3-cli + pdo_mysql)"
    docker build -t "$PHP_IMAGE" - <<'EOF'
FROM php:8.3-cli
RUN docker-php-ext-install pdo_mysql
EOF
  fi
  echo "==> Serving with Docker (Ctrl+C to stop)"
  echo
  exec docker run --rm --network host \
    -v "$ROOT:/app" -w /app \
    "$PHP_IMAGE" \
    php -S "${HOST}:${PORT}" -t public public/router.php
fi

echo "==> Serving with host PHP $(php -r 'echo PHP_VERSION;') (Ctrl+C to stop)"
echo
exec php -S "${HOST}:${PORT}" -t public public/router.php
