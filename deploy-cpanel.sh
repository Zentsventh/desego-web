#!/usr/bin/env bash
set -Eeuo pipefail

validate_assets() {
    "$1" -r '
        $build = $argv[1];
        $manifest = json_decode(file_get_contents($build."/manifest.json"), true, flags: JSON_THROW_ON_ERROR);
        if (! isset($manifest["resources/css/app.css"]["file"], $manifest["resources/js/app.tsx"]["file"])) {
            fwrite(STDERR, "Vite manifest is missing the application entry points.\n");
            exit(1);
        }

        $files = [];
        foreach ($manifest as $entry) {
            foreach (array_merge([$entry["file"]], $entry["css"] ?? [], $entry["assets"] ?? []) as $file) {
                if (! is_string($file) || ! preg_match("~^assets/[a-zA-Z0-9_./-]+$~D", $file)
                    || str_contains($file, "..") || ! is_file($build."/".$file) || filesize($build."/".$file) === 0) {
                    fwrite(STDERR, "Vite asset is missing, empty, or invalid: ".(string) $file."\n");
                    exit(1);
                }
                $files[$file] = true;
            }

            foreach (array_merge($entry["imports"] ?? [], $entry["dynamicImports"] ?? []) as $import) {
                if (! isset($manifest[$import])) {
                    fwrite(STDERR, "Vite chunk is missing from the manifest: ".$import."\n");
                    exit(1);
                }
            }
        }

        echo implode("\n", array_keys($files))."\n";
    ' "$2"
}

if [[ "${1:-}" == "--validate-assets" ]]; then
    validate_assets php "${2:-public/build}"
    exit
fi

REPOSITORY_PATH="/home/zentdev/repositories/desego-web"
DOCUMENT_ROOT="/home/zentdev/public_html/desego"
PRODUCTION_URL="https://desego.zentdev.store"
RELEASES_PATH="/home/zentdev/.desego-deploy/releases"
LOCK_PATH="/home/zentdev/.desego-deploy.lock"
LAST_DEPLOYED_PATH="/home/zentdev/.desego-deploy-last-commit"
LOG_PATH="/home/zentdev/logs/desego-deploy.log"
GIT_BIN="/usr/local/cpanel/3rdparty/bin/git"
PHP_BIN=""

if [[ ! -x "$GIT_BIN" ]]; then
    GIT_BIN="$(command -v git)"
fi

published_paths=()
public_temp=""
status_temp=""

replace_file() {
    local source="$1" target="$2"
    public_temp="$(mktemp "${target%/*}/.desego-XXXXXXXX")"
    cp -aT "$source" "$public_temp" && mv -fT "$public_temp" "$target" || return 1
    public_temp=""
}

publish_file() {
    local path="$1" source="$2" target="$DOCUMENT_ROOT/$1"
    mkdir -p "${target%/*}"
    if [[ -e "$target" || -L "$target" ]]; then
        mkdir -p "$backup/$(dirname "$path")"
        cp -aT "$target" "$backup/$path"
    fi
    published_paths+=("$path")
    replace_file "$source" "$target"
}

finish_deployment() {
    local status=$? path index
    if [[ -n "${release:-}" ]]; then
        rm -f -- "$release/http.headers" "$release/http.body" || true
    fi
    if [[ "$status" -ne 0 ]]; then
        if [[ -n "$public_temp" ]]; then
            rm -f -- "$public_temp"
        fi
        if [[ -n "$status_temp" ]]; then
            rm -f -- "$status_temp"
        fi
        if (( ${#published_paths[@]} > 0 )); then
            echo "Deployment failed. Restoring the previously published files."
            set +e
            for ((index=${#published_paths[@]}-1; index>=0; index--)); do
                path="${published_paths[index]}"
                if [[ -e "$backup/$path" || -L "$backup/$path" ]]; then
                    replace_file "$backup/$path" "$DOCUMENT_ROOT/$path" || echo "Could not restore $path."
                else
                    rm -f -- "$DOCUMENT_ROOT/$path" || echo "Could not remove $path."
                fi
            done
        fi
    fi
    return "$status"
}

trap finish_deployment EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

mkdir -p "$(dirname "$LOG_PATH")"
exec >>"$LOG_PATH" 2>&1
mode="${1:-}"
printf '\n[%s] Starting deployment (%s).\n' "$(date --iso-8601=seconds)" "$mode"

if [[ "$mode" != "--auto" && "$mode" != "--deploy" ]]; then
    echo "Usage: deploy-cpanel.sh --auto|--deploy|--validate-assets [directory]"
    exit 2
fi

if [[ ! -d "$REPOSITORY_PATH/.git" || ! -f "$REPOSITORY_PATH/.env" ]]; then
    echo "Repository or production .env file is missing."
    exit 1
fi

exec 9>"$LOCK_PATH"
if ! flock -n 9; then
    echo "Another deployment is already running."
    exit 1
fi

cd "$REPOSITORY_PATH"
if [[ -n "$("$GIT_BIN" status --porcelain)" ]]; then
    echo "Refusing to deploy: the cPanel checkout has local changes."
    exit 1
fi
if [[ ! -d storage || ! -w storage ]]; then
    echo "The checkout's shared storage directory must exist and be writable."
    exit 1
fi

current_commit="$("$GIT_BIN" rev-parse HEAD)"
target_commit="$current_commit"
if [[ "$mode" == "--auto" ]]; then
    GIT_TERMINAL_PROMPT=0 "$GIT_BIN" fetch --quiet origin main
    target_commit="$("$GIT_BIN" rev-parse FETCH_HEAD)"
    active_manifest="$(readlink "$DOCUMENT_ROOT/build/manifest.json" || true)"
    if [[ "$(cat "$LAST_DEPLOYED_PATH" 2>/dev/null || true)" == "$target_commit" ]] \
        && [[ "$active_manifest" =~ ^manifest-($target_commit-[a-zA-Z0-9]{8})\.json$ ]] \
        && [[ -f "$DOCUMENT_ROOT/build/$active_manifest" && -f "$RELEASES_PATH/${BASH_REMATCH[1]}/bootstrap/app.php" ]]; then
        echo "Commit $target_commit is already deployed."
        exit 0
    fi
fi

asset_source_commit="$("$GIT_BIN" show "$target_commit:public/build/source-commit.txt" 2>/dev/null || true)"
if [[ ! "$asset_source_commit" =~ ^[0-9a-f]{40}$ ]] \
    || ! "$GIT_BIN" merge-base --is-ancestor "$asset_source_commit" "$target_commit" \
    || ! "$GIT_BIN" diff --quiet "$asset_source_commit" "$target_commit" -- resources package.json package-lock.json vite.config.js tsconfig.json; then
    echo "Production assets are outdated or missing. Wait for Build cPanel production assets, then update and deploy again."
    exit 1
fi

if [[ "$target_commit" != "$current_commit" ]]; then
    "$GIT_BIN" merge --ff-only "$target_commit"
fi

for candidate in /opt/cpanel/ea-php83/root/usr/bin/php /usr/local/bin/ea-php83 /usr/local/bin/ea-php84 "$(command -v php || true)"; do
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

mkdir -p "$DOCUMENT_ROOT/build" "$DOCUMENT_ROOT/uploads" "$RELEASES_PATH"
release="$(mktemp -d "$RELEASES_PATH/$target_commit-XXXXXXXX")"
chmod 750 "$release"
release_id="${release##*/}"
backup="$release/previous-public"
mkdir -p "$backup"
"$GIT_BIN" archive "$target_commit" app artisan bootstrap composer.json composer.lock config database public resources routes \
    | tar -x -C "$release"
mv "$release/public" "$release/staged-public"
staged_public="$release/staged-public"
validate_assets "$PHP_BIN" "$staged_public/build" > "$release/vite-assets.txt"

ln -s "$DOCUMENT_ROOT" "$release/public"
ln -s "$REPOSITORY_PATH/.env" "$release/.env"
ln -s "$REPOSITORY_PATH/storage" "$release/storage"

if [[ -f vendor/autoload.php && -f vendor/composer/installed.json ]] && "$PHP_BIN" -r '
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
    cp -a vendor "$release/vendor"
else
    composer_bin=""
    for candidate in /home/zentdev/ferreteria-kimora-app/composer.phar "$HOME/composer.phar" /usr/local/bin/composer /opt/cpanel/composer/bin/composer "$(command -v composer || true)"; do
        if [[ -n "$candidate" && -f "$candidate" ]] && "$PHP_BIN" "$candidate" --version --no-ansi 2>/dev/null | grep -q '^Composer version '; then
            composer_bin="$candidate"
            break
        fi
    done

    if [[ -z "$composer_bin" ]]; then
        echo "Production dependencies are missing or outdated. Run Preparar DESEGO para cPanel for this revision and extract vendor/ into the private checkout using File Manager."
        exit 1
    fi

    "$PHP_BIN" "$composer_bin" --working-dir="$release" install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress
fi

cd "$release"
export DESEGO_UPLOAD_PATH="$DOCUMENT_ROOT/uploads"

"$PHP_BIN" -r '
    require "vendor/autoload.php";
    $env = Dotenv\Dotenv::parse(file_get_contents(".env"));
    $uploadPath = rtrim((string) ($env["DESEGO_UPLOAD_PATH"] ?? ""), "/");
    $valid = ($env["APP_ENV"] ?? null) === "production"
        && filter_var($env["APP_DEBUG"] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === false
        && filter_var($env["SESSION_SECURE_COOKIE"] ?? "true", FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true
        && filter_var($env["SESSION_HTTP_ONLY"] ?? "true", FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true
        && parse_url((string) ($env["APP_URL"] ?? ""), PHP_URL_SCHEME) === "https"
        && trim((string) ($env["APP_KEY"] ?? "")) !== ""
        && ($env["DB_CONNECTION"] ?? null) === "mysql"
        && ($uploadPath === "" || $uploadPath === getenv("DESEGO_UPLOAD_PATH"));
    if (! $valid) {
        fwrite(STDERR, "Production .env must use production mode, HTTPS, secure HTTP-only cookies, APP_KEY, MySQL, and the published uploads directory.\n");
        exit(1);
    }
'

for cache_command in config:cache event:cache route:cache view:cache; do
    "$PHP_BIN" artisan "$cache_command" --no-interaction
done

pending="$("$PHP_BIN" -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $migrator = $app->make("migrator");
    if (! $migrator->repositoryExists()) {
        fwrite(STDERR, "The existing production migration table is required.\n");
        exit(1);
    }
    $pending = array_diff(array_keys($migrator->getMigrationFiles([database_path("migrations")])), $migrator->getRepository()->getRan());
    echo implode("\n", $pending);
')"
if [[ -n "$pending" ]]; then
    qr_migration="2026_11_30_170924_allow_self_service_table_check_in"
    if [[ "$pending" != "$qr_migration" ]]; then
        printf 'Pending migrations that require deployment review:\n%s\n' "$pending"
        exit 1
    fi

    "$PHP_BIN" artisan desego:backup --no-interaction
    "$PHP_BIN" artisan migrate --path="database/migrations/$qr_migration.php" --force --no-interaction
fi

while IFS= read -r asset; do
    target="$DOCUMENT_ROOT/build/$asset"
    mkdir -p "${target%/*}"
    if [[ -e "$target" ]]; then
        if ! cmp -s "$staged_public/build/$asset" "$target"; then
            echo "Existing fingerprinted asset has different contents: $asset"
            exit 1
        fi
    else
        replace_file "$staged_public/build/$asset" "$target"
    fi
done < "$release/vite-assets.txt"

# Preserve cPanel's PHP handler while replacing the application's rewrite rules.
if [[ -f "$DOCUMENT_ROOT/.htaccess" ]]; then
    awk '/^# php -- BEGIN cPanel-generated handler/ { handler = 1; print "" } handler { print } /^# php -- END cPanel-generated handler/ { handler = 0 }' \
        "$DOCUMENT_ROOT/.htaccess" >> "$staged_public/.htaccess"
fi
while IFS= read -r -d '' source; do
    path="${source#"$staged_public/"}"
    if ! cmp -s "$source" "$DOCUMENT_ROOT/$path"; then
        publish_file "$path" "$source"
    fi
done < <(find "$staged_public" \( -path "$staged_public/build" -o -path "$staged_public/uploads" \) -prune -o -type f -print0)

# Tracked catalog images are a fallback for fresh installations.
if [[ -d "$staged_public/uploads" ]]; then
    cp -an "$staged_public/uploads/." "$DOCUMENT_ROOT/uploads/"
fi

http_request=(curl --silent --show-error --fail --connect-timeout 5 --max-time 15 --header 'Cache-Control: no-cache')

while IFS= read -r asset; do
    if ! response="$("${http_request[@]}" --output /dev/null --write-out '%{http_code} %{content_type}' "$PRODUCTION_URL/build/$asset?deploy=$release_id")"; then
        echo "HTTP validation failed for $asset: $response"
        exit 1
    fi
    case "${asset##*.}" in
        js|mjs) expected='200 (text|application)/(java|ecma)script([[:space:];]|$)' ;;
        css) expected='200 text/css([[:space:];]|$)' ;;
        svg) expected='200 image/svg\+xml([[:space:];]|$)' ;;
        png|gif|webp|avif) expected="200 image/${asset##*.}([[:space:];]|$)" ;;
        jpg|jpeg) expected='200 image/jpeg([[:space:];]|$)' ;;
        woff|woff2) expected='200 (font/woff2?|application/(font-woff|x-font-woff|octet-stream))([[:space:];]|$)' ;;
        *) expected='200 [^[:space:]]+/[^[:space:]]+' ;;
    esac
    if [[ ! "$response" =~ $expected ]]; then
        echo "Unexpected status or MIME type for $asset: $response"
        exit 1
    fi
done < "$release/vite-assets.txt"

publish_file build/source-commit.txt "$staged_public/build/source-commit.txt"
replace_file "$staged_public/build/manifest.json" "$DOCUMENT_ROOT/build/manifest-$release_id.json"
ln -s "manifest-$release_id.json" "$release/manifest.json"
publish_file build/manifest.json "$release/manifest.json"

entry="$("$PHP_BIN" -r 'echo json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR)["resources/js/app.tsx"]["file"];' "$staged_public/build/manifest.json")"
check_page() {
    local route="$1" component="$2" status attempt
    for attempt in 1 2 3; do
        if status="$("${http_request[@]}" --dump-header "$release/http.headers" --output "$release/http.body" \
            --write-out '%{http_code}' "$PRODUCTION_URL$route?deploy=$release_id")" \
            && [[ "$status" == "200" ]] \
            && grep -iq "^X-Desego-Release: $release_id[[:space:]]*$" "$release/http.headers" \
            && grep -Fq "/build/$entry" "$release/http.body" \
            && "$PHP_BIN" -r '
                if (! preg_match("~data-page=\"([^\"]+)\"~", file_get_contents($argv[1]), $data)) {
                    exit(1);
                }
                $page = json_decode(html_entity_decode($data[1], ENT_QUOTES | ENT_HTML5, "UTF-8"), true);
                exit(($page["component"] ?? null) === $argv[2] ? 0 : 1);
            ' "$release/http.body" "$component"; then
            echo "HTTP verified $route"
            return
        fi
        sleep 1
    done
    echo "HTTP validation failed for $route (status: ${status:-unavailable})."
    return 1
}

check_page / Restaurant/Store
check_page /carta Restaurant/Store
check_page /admin Restaurant/Auth
check_page /ingresar Restaurant/Auth

status_temp="$(mktemp "$LAST_DEPLOYED_PATH-XXXXXXXX")"
printf '%s\n' "$target_commit" > "$status_temp"
mv -fT "$status_temp" "$LAST_DEPLOYED_PATH"
status_temp=""
printf '[%s] Deployment verified (%s).\n' "$(date --iso-8601=seconds)" "$release_id"
rm -rf -- "$staged_public" || echo "Could not remove staging files from $release."
