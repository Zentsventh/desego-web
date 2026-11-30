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
                failed_document_root="${DOCUMENT_ROOT}.failed-${current_commit:-unknown}"
                if [[ ! -e "$failed_document_root" ]]; then
                    mv "$DOCUMENT_ROOT" "$failed_document_root" || true
                fi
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
    exit 0
fi

cd "$REPOSITORY_PATH"

if [[ "${1:-}" == "--auto" ]]; then
    git fetch --quiet origin main
    current_commit="$(git rev-parse HEAD)"
    remote_commit="$(git rev-parse origin/main)"

    if [[ "$current_commit" == "$remote_commit" ]]; then
        echo "Already up to date."
        exit 0
    fi

    if [[ -n "$(git status --porcelain)" ]]; then
        echo "Refusing to deploy: the cPanel repository has local changes."
        git status --short
        exit 1
    fi

    if ! git diff --quiet "$current_commit" "$remote_commit" -- composer.json composer.lock && ! command -v composer >/dev/null 2>&1; then
        echo "Composer dependencies changed, but Composer is unavailable. Install it before allowing this update."
        exit 1
    fi

    git merge --ff-only origin/main
elif [[ "${1:-}" != "--deploy" ]]; then
    echo "Usage: deploy-cpanel.sh --auto|--deploy"
    exit 2
fi

current_commit="$(git rev-parse HEAD)"
last_deployed_commit="$(cat "$LAST_DEPLOYED_PATH" 2>/dev/null || true)"
if [[ "$last_deployed_commit" == "$current_commit" ]]; then
    echo "Commit $current_commit is already deployed."
    exit 0
fi

composer_lock_changed=false

if [[ -f public/build/source-commit.txt ]]; then
    asset_source_commit="$(cat public/build/source-commit.txt 2>/dev/null || true)"
    expected_asset_source_commit="$(git rev-parse "${current_commit}^" 2>/dev/null || true)"

    if [[ -n "$asset_source_commit" && "$asset_source_commit" != "$expected_asset_source_commit" && "$asset_source_commit" != "$current_commit" ]]; then
        echo "Warning: source-commit.txt ($asset_source_commit) differs from HEAD^ ($expected_asset_source_commit); proceeding with manifest validation."
    fi
fi

if [[ -n "$last_deployed_commit" ]] && git cat-file -e "$last_deployed_commit^{commit}" 2>/dev/null; then
    if ! git diff --quiet "$last_deployed_commit" "$current_commit" -- composer.json composer.lock; then
        composer_lock_changed=true
    fi
fi

if [[ ! -x "$PHP_BIN" ]]; then
    PHP_BIN="$(command -v php || true)"
fi

if [[ -z "$PHP_BIN" ]]; then
    echo "PHP CLI was not found. Set PHP_BIN in deploy-cpanel.sh to the hosting PHP 8.3+ binary."
    exit 1
fi

if ! "$PHP_BIN" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);'; then
    echo "The selected PHP CLI is older than 8.3. Set PHP_BIN to the hosting PHP 8.3+ binary."
    exit 1
fi

if [[ ! -f vendor/autoload.php ]]; then
    if command -v composer >/dev/null 2>&1; then
        composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress
    else
        echo "Composer dependencies are missing. Install production dependencies before deploying."
        exit 1
    fi
fi

if ! DOCUMENT_ROOT="$DOCUMENT_ROOT" "$PHP_BIN" -r '
    require "vendor/autoload.php";
    $envContent = file_get_contents(".env");
    $environment = Dotenv\Dotenv::parse($envContent);
    $documentRoot = rtrim((string) getenv("DOCUMENT_ROOT"), DIRECTORY_SEPARATOR);
    $defaultUploadPath = $documentRoot.DIRECTORY_SEPARATOR."uploads";
    $uploadPath = rtrim((string) ($environment["DESEGO_UPLOAD_PATH"] ?? ""), DIRECTORY_SEPARATOR);

    if ($uploadPath === "" && $documentRoot !== "") {
        file_put_contents(".env", rtrim($envContent)."\nDESEGO_UPLOAD_PATH=".$defaultUploadPath."\n");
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

if [[ "$composer_lock_changed" == "true" ]]; then
    if command -v composer >/dev/null 2>&1; then
        composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress
    else
        echo "Warning: composer.lock changed, but composer CLI is not in PATH; keeping existing vendor/ directory."
    fi
fi

if [[ ! -f public/build/manifest.json ]]; then
    echo "Refusing deployment because the Vite production manifest is missing. Build assets before deploying."
    exit 1
fi

if ! "$PHP_BIN" -r '
    $manifest = json_decode(file_get_contents("public/build/manifest.json"), true, flags: JSON_THROW_ON_ERROR);
    if (! is_array($manifest) || $manifest === []) {
        fwrite(STDERR, "The Vite production manifest is empty or invalid.\n");
        exit(1);
    }

    foreach ($manifest as $entry) {
        $assets = array_merge(
            isset($entry["file"]) ? [$entry["file"]] : [],
            $entry["css"] ?? [],
        );

        foreach ($assets as $asset) {
            if (! is_string($asset) || str_starts_with($asset, "/") || str_contains($asset, "..") || ! is_file("public/build/".$asset)) {
                fwrite(STDERR, "A file referenced by public/build/manifest.json is missing or invalid: ".(string) $asset."\n");
                exit(1);
            }
        }
    }
'; then
    echo "Refusing deployment because the Vite production assets are incomplete."
    exit 1
fi

STAGING_DOCUMENT_ROOT="${DOCUMENT_ROOT}.staging-${current_commit}"
PREVIOUS_DOCUMENT_ROOT="${DOCUMENT_ROOT}.previous-${current_commit}"

if [[ -e "$STAGING_DOCUMENT_ROOT" || -e "$PREVIOUS_DOCUMENT_ROOT" ]]; then
    echo "Refusing deployment because a staging or previous document root already exists for this commit."
    exit 1
fi

mkdir -p "$STAGING_DOCUMENT_ROOT"
if [[ -d "$DOCUMENT_ROOT" ]]; then
    /bin/cp -a "$DOCUMENT_ROOT/." "$STAGING_DOCUMENT_ROOT/"
fi
/bin/cp -a public/. "$STAGING_DOCUMENT_ROOT/"

"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan optimize

mv "$DOCUMENT_ROOT" "$PREVIOUS_DOCUMENT_ROOT"
mv "$STAGING_DOCUMENT_ROOT" "$DOCUMENT_ROOT"

printf '%s\n' "$current_commit" > "$LAST_DEPLOYED_PATH"
printf '[%s] Deployment completed at commit %s.\n' "$(date --iso-8601=seconds)" "${current_commit:0:7}"
