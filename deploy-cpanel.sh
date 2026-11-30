#!/usr/bin/env bash
set -Eeuo pipefail

REPOSITORY_PATH="/home/zentdev/repositories/desego-web"
DOCUMENT_ROOT="/home/zentdev/public_html/desego"
LOCK_PATH="/home/zentdev/.desego-deploy.lock"
LAST_DEPLOYED_PATH="/home/zentdev/.desego-deploy-last-commit"
LOG_PATH="/home/zentdev/logs/desego-deploy.log"
PHP_BIN="/usr/local/bin/ea-php84"
STAGING_DOCUMENT_ROOT=""
PREVIOUS_DOCUMENT_ROOT=""

restore_document_root_on_failure() {
    deployment_status=$?

    if [[ "$deployment_status" -ne 0 ]]; then
        if [[ -n "$PREVIOUS_DOCUMENT_ROOT" && -d "$PREVIOUS_DOCUMENT_ROOT" ]]; then
            if [[ -e "$DOCUMENT_ROOT" ]]; then
                mv "$DOCUMENT_ROOT" "${PREVIOUS_DOCUMENT_ROOT}.failed" || true
            fi

            if [[ ! -e "$DOCUMENT_ROOT" ]]; then
                mv "$PREVIOUS_DOCUMENT_ROOT" "$DOCUMENT_ROOT" || true
            fi
        fi

        if [[ -n "$STAGING_DOCUMENT_ROOT" && -d "$STAGING_DOCUMENT_ROOT" ]]; then
            rm -rf -- "$STAGING_DOCUMENT_ROOT"
        fi
    fi

    return "$deployment_status"
}

trap restore_document_root_on_failure EXIT

mkdir -p "$(dirname "$LOG_PATH")"
exec >>"$LOG_PATH" 2>&1
printf '\n[%s] Starting deployment (%s).\n' "$(date --iso-8601=seconds)" "${1:-manual}"

if [[ ! -d "$REPOSITORY_PATH/.git" || ! -f "$REPOSITORY_PATH/.env" ]]; then
    echo "Repository or production .env file is missing."
    exit 1
fi

mkdir -p "$DOCUMENT_ROOT"
exec 9>"$LOCK_PATH"
if ! flock -n 9; then
    echo "Another deployment is already running."
    exit 1
fi

cd "$REPOSITORY_PATH"

mode="${1:-}"
if [[ "$mode" == "--auto" ]]; then
    git fetch --quiet origin main
    current_commit="$(git rev-parse HEAD)"
    remote_commit="$(git rev-parse origin/main)"

    if [[ -n "$(git status --porcelain)" ]]; then
        echo "Refusing to deploy: the cPanel repository has local changes."
        git status --short
        exit 1
    fi

    if [[ "$current_commit" != "$remote_commit" ]]; then
        git merge --ff-only origin/main
    fi
elif [[ "$mode" != "--deploy" ]]; then
    echo "Usage: deploy-cpanel.sh --auto|--deploy"
    exit 2
fi

current_commit="$(git rev-parse HEAD)"
last_deployed_commit="$(cat "$LAST_DEPLOYED_PATH" 2>/dev/null || true)"
if [[ "$mode" == "--auto" && "$last_deployed_commit" == "$current_commit" ]]; then
    echo "Commit $current_commit is already deployed."
    exit 0
fi

asset_source_commit="$(git show "$current_commit:public/build/source-commit.txt" 2>/dev/null || true)"
if [[ ! "$asset_source_commit" =~ ^[0-9a-f]{40}$ ]] \
    || ! git diff --quiet "$asset_source_commit" "$current_commit" -- resources package.json package-lock.json vite.config.js tsconfig.json; then
    echo "Production assets are outdated or missing. Wait for Build cPanel production assets, then update and deploy again."
    exit 1
fi

preferred_php="$PHP_BIN"
PHP_BIN=""
for candidate in "$preferred_php" /usr/local/bin/ea-php83 "$(command -v php || true)"; do
    if [[ -n "$candidate" && -x "$candidate" ]] \
        && "$candidate" -r 'exit(PHP_VERSION_ID >= 80300 && PHP_VERSION_ID < 90000 && extension_loaded("pdo_mysql") ? 0 : 1);'; then
        PHP_BIN="$candidate"
        break
    fi
done

if [[ -z "$PHP_BIN" ]]; then
    echo "No compatible PHP CLI was found. Enable PHP 8.3 or later with pdo_mysql."
    exit 1
fi

if [[ ! -f vendor/autoload.php || ! -f vendor/composer/installed.json ]] || ! "$PHP_BIN" -r '
    $locked = json_decode(file_get_contents("composer.lock"), true, flags: JSON_THROW_ON_ERROR)["packages"];
    $installed = json_decode(file_get_contents("vendor/composer/installed.json"), true, flags: JSON_THROW_ON_ERROR)["packages"];
    $installedByName = array_column($installed, null, "name");

    foreach ($locked as $package) {
        $actual = $installedByName[$package["name"]] ?? [];
        if (($actual["version"] ?? null) !== $package["version"]
            || ($actual["source"]["reference"] ?? null) !== ($package["source"]["reference"] ?? null)) {
            exit(1);
        }
    }
'; then
    composer_bin=""
    for candidate in "$HOME/composer.phar" /usr/local/bin/composer /opt/cpanel/composer/bin/composer "$(command -v composer || true)"; do
        if [[ -n "$candidate" && -f "$candidate" ]] && "$PHP_BIN" "$candidate" --version --no-ansi 2>/dev/null | grep -q '^Composer version '; then
            composer_bin="$candidate"
            break
        fi
    done

    if [[ -z "$composer_bin" ]]; then
        echo "Production dependencies are missing or outdated. Run Preparar DESEGO para cPanel for this revision and extract vendor/ into the private repository via File Manager."
        exit 1
    fi

    "$PHP_BIN" "$composer_bin" install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress
fi

if ! DOCUMENT_ROOT="$DOCUMENT_ROOT" "$PHP_BIN" -r '
    require "vendor/autoload.php";
    $envContent = file_get_contents(".env");
    $environment = Dotenv\Dotenv::parse($envContent);
    $documentRoot = rtrim((string) getenv("DOCUMENT_ROOT"), DIRECTORY_SEPARATOR);
    $defaultUploadPath = $documentRoot.DIRECTORY_SEPARATOR."uploads";
    $uploadPath = rtrim((string) ($environment["DESEGO_UPLOAD_PATH"] ?? ""), DIRECTORY_SEPARATOR);

    if ($uploadPath === "" && $documentRoot !== "") {
        if (file_put_contents(".env", rtrim($envContent)."\nDESEGO_UPLOAD_PATH=".$defaultUploadPath."\n", LOCK_EX) === false) {
            fwrite(STDERR, "Could not save DESEGO_UPLOAD_PATH in .env.\n");
            exit(1);
        }
        $environment["DESEGO_UPLOAD_PATH"] = $defaultUploadPath;
        $uploadPath = $defaultUploadPath;
    }

    $debug = filter_var($environment["APP_DEBUG"] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    $secureCookie = filter_var($environment["SESSION_SECURE_COOKIE"] ?? "true", FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    $httpOnlyCookie = filter_var($environment["SESSION_HTTP_ONLY"] ?? "true", FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    $applicationUrl = parse_url((string) ($environment["APP_URL"] ?? ""));
    $valid = ($environment["APP_ENV"] ?? null) === "production"
        && $debug === false
        && $secureCookie === true
        && $httpOnlyCookie === true
        && is_array($applicationUrl)
        && strtolower((string) ($applicationUrl["scheme"] ?? "")) === "https"
        && ! empty($applicationUrl["host"])
        && trim((string) ($environment["APP_KEY"] ?? "")) !== ""
        && ($environment["DB_CONNECTION"] ?? null) === "mysql"
        && $documentRoot !== ""
        && $uploadPath === $defaultUploadPath;

    if (! $valid) {
        fwrite(STDERR, "Production .env must use production mode, disable debug, use HTTPS and secure HTTP-only cookies, set APP_KEY, use MySQL, and point DESEGO_UPLOAD_PATH to the document root uploads directory.\n");
        exit(1);
    }
'; then
    echo "Refusing deployment because the production environment configuration is unsafe or incomplete."
    exit 1
fi

UPLOADS_PATH="$DOCUMENT_ROOT/uploads"
mkdir -p "$UPLOADS_PATH"

for writable_path in storage bootstrap/cache "$DOCUMENT_ROOT" "$UPLOADS_PATH"; do
    if [[ ! -d "$writable_path" || ! -w "$writable_path" ]]; then
        echo "Refusing deployment because $writable_path must exist and be writable by the deployment account."
        exit 1
    fi
done

if [[ ! -f public/build/manifest.json ]]; then
    echo "Refusing deployment because the Vite production manifest is missing. Build assets before deploying."
    exit 1
fi

if ! "$PHP_BIN" -r '
    $manifest = json_decode(file_get_contents("public/build/manifest.json"), true, flags: JSON_THROW_ON_ERROR);
    if (! isset($manifest["resources/css/app.css"]["file"], $manifest["resources/js/app.tsx"]["file"])) {
        fwrite(STDERR, "The Vite production manifest is missing the application entry points.\n");
        exit(1);
    }

    foreach ($manifest as $entry) {
        $assets = array_merge(
            isset($entry["file"]) ? [$entry["file"]] : [],
            $entry["css"] ?? [],
            $entry["assets"] ?? [],
        );

        foreach ($assets as $asset) {
            if (! is_string($asset) || str_starts_with($asset, "/") || str_contains($asset, "..") || ! is_file("public/build/".$asset)) {
                fwrite(STDERR, "A file referenced by public/build/manifest.json is missing or invalid: ".(string) $asset."\n");
                exit(1);
            }
        }

        foreach (array_merge($entry["imports"] ?? [], $entry["dynamicImports"] ?? []) as $import) {
            if (! isset($manifest[$import])) {
                fwrite(STDERR, "A Vite chunk is missing from the manifest: ".$import."\n");
                exit(1);
            }
        }
    }
'; then
    echo "Refusing deployment because the Vite production assets are incomplete."
    exit 1
fi

STAGING_DOCUMENT_ROOT="$(mktemp -d "${DOCUMENT_ROOT}.staging-XXXXXXXX")"
PREVIOUS_DOCUMENT_ROOT="${DOCUMENT_ROOT}.previous-${current_commit:0:7}-${STAGING_DOCUMENT_ROOT##*-}"
/bin/cp -a "$DOCUMENT_ROOT/." "$STAGING_DOCUMENT_ROOT/"
git archive "$current_commit" public | tar -x -C "$STAGING_DOCUMENT_ROOT" --strip-components=1
rm -f -- "$STAGING_DOCUMENT_ROOT/hot"
if [[ -f "$DOCUMENT_ROOT/.htaccess" ]]; then
    awk '/^# php -- BEGIN cPanel-generated handler/ { handler = 1; print "" } handler { print } /^# php -- END cPanel-generated handler/ { handler = 0 }' \
        "$DOCUMENT_ROOT/.htaccess" >> "$STAGING_DOCUMENT_ROOT/.htaccess"
fi

chmod --reference="$DOCUMENT_ROOT" "$STAGING_DOCUMENT_ROOT"
"$PHP_BIN" artisan config:clear --no-interaction
"$PHP_BIN" artisan migrate --force --no-interaction
"$PHP_BIN" artisan optimize --no-interaction

mv "$DOCUMENT_ROOT" "$PREVIOUS_DOCUMENT_ROOT"
mv "$STAGING_DOCUMENT_ROOT" "$DOCUMENT_ROOT"

printf '%s\n' "$current_commit" > "$LAST_DEPLOYED_PATH"
printf '[%s] Deployment completed at commit %s.\n' "$(date --iso-8601=seconds)" "${current_commit:0:7}"
