#!/bin/bash
# macOS: runs the suite on each PHP given, in one job:
#
#   bash .github/scripts/cells.sh "8.4:nts 8.4:zts 8.5:nts"
#
# A cell is <major.minor>:<nts|zts>. Each PHP is the Homebrew keg a user installs: php@<series>
# from Homebrew, php@<series>-zts from shivammathur/php. A keg that is already there is used as it
# is; a missing one is installed. An install is judged by what it left, never by Homebrew's exit
# code: on a runner that already has another PHP linked, Homebrew installs the keg, cannot link
# it, and reports that as a failure, while this script runs each PHP from its own keg and needs no
# link.
#
# The extensions are built here, for each PHP, from the 0.12.x branch of php-io-extensions: the
# package follows that line ahead of what the tap has released, as ext-appkit's own CI does. The
# painters use posi buffers and the AppKit sleeper uses kqueue. A thread-safe PHP also gets
# ext-parallel, at the commit the tap pins, which builds on every PHP line: the thread-route tests
# run in a parallel\Runtime. A cell missing an extension fails here, where its tests would
# otherwise skip and pass a cell that tested nothing.
#
# venusian/topside is the 0.12.x branch too, resolved by Composer from a checkout made here.
# Composer resolves afresh for each PHP series.
#
# Everything is made under the runner's temporary folder: the copy the suite runs in, the builds,
# the checkout of topside and one ini folder per PHP. Nothing is written into a keg or its scan
# folder, so a runner that keeps its Homebrew between jobs, or shares it with other jobs, is left
# as it was. The suite's PHP reads its own ini folder and nothing else of the machine's, through
# PHPRC and PHP_INI_SCAN_DIR.
#
# The suite opens real windows, so the job needs a logged-in graphical session.
set -euo pipefail

CELLS="${1:?usage: cells.sh \"<major.minor>:<nts|zts> ...\"}"

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
WORK="${RUNNER_TEMP:-$(mktemp -d)}/cells"
SUITE="$WORK/suite"
SOURCES="$WORK/sources"
SUMMARY="${GITHUB_STEP_SUMMARY:-/dev/null}"
# A run of the suite that has not ended in this many seconds is hung: it is stopped, with its
# output so far, and does not hold the runner until the job's own limit.
SUITE_LIMIT=600
EXTENSIONS="posi kqueue appkit avkit"
PARALLEL=42d29ef42f99992d21d270e47a86b39ef5e9d660

export PATH="/opt/homebrew/bin:$PATH"
export HOMEBREW_NO_INSTALL_CLEANUP=1 HOMEBREW_NO_ENV_HINTS=1 XDEBUG_MODE=off
PREFIX="$(brew --prefix)"
CPUS="$(sysctl -n hw.ncpu)"

rm -rf "$WORK"
mkdir -p "$SUITE" "$SOURCES"
rsync -a --exclude .git --exclude vendor --exclude composer.lock "$ROOT/" "$SUITE/"

command -v composer > /dev/null || brew install --quiet composer || true
COMPOSER="$(command -v composer)" || { echo "Composer is not on this runner and Homebrew did not install it" >&2; exit 1; }
# phpize makes each extension's configure script with autoconf.
command -v autoconf > /dev/null || brew install --quiet autoconf || true
command -v autoconf > /dev/null || { echo "autoconf is not on this runner and Homebrew did not install it" >&2; exit 1; }

echo "::group::Sources"
for ext in $EXTENSIONS; do
    git clone --quiet --depth 1 --branch 0.12.x "https://github.com/php-io-extensions/$ext.git" "$SOURCES/$ext"
    echo "ext-$ext $(git -C "$SOURCES/$ext" rev-parse --short HEAD)"
done
mkdir -p "$SOURCES/parallel"
curl -fsSL "https://github.com/krakjoe/parallel/archive/$PARALLEL.tar.gz" | tar -xz --strip-components 1 -C "$SOURCES/parallel"
git clone --quiet --depth 1 --branch 0.12.x https://github.com/VenusianPHP/topside.git "$WORK/topside"
echo "venusian/topside $(git -C "$WORK/topside" rev-parse --short HEAD)"
(cd "$SUITE" && "$COMPOSER" config repositories.topside "{\"type\": \"path\", \"url\": \"$WORK/topside\", \"options\": {\"symlink\": false}}")
echo "::endgroup::"

printf '| PHP | Version | Suite | Tests | Without AVKit | Result |\n|---|---|---|---|---|---|\n' >> "$SUMMARY"

resolved=""
for cell in $CELLS; do
    series="${cell%%:*}"
    ts="${cell##*:}"
    [[ "$ts" == nts || "$ts" == zts ]] || { echo "$cell: the part after the colon is nts or zts" >&2; exit 1; }
    keg="php@$series"
    if [[ "$ts" == zts ]]; then
        keg="php@$series-zts"
    fi
    bin="$PREFIX/opt/$keg/bin"

    echo "::group::PHP $series $ts"
    if [[ ! -x "$bin/php" ]]; then
        if [[ "$ts" == zts ]]; then
            # The newest series is an alias in this tap (php@8.6-zts is php-zts), and Homebrew
            # installs no alias from a tap it does not trust.
            { brew tap shivammathur/php && brew trust --tap shivammathur/php; } || true
            brew install --quiet "shivammathur/php/$keg" || true
        else
            brew install --quiet "$keg" || true
        fi
        [[ -x "$bin/php" ]] || { echo "Homebrew installed no PHP at $bin/php for $keg" >&2; exit 1; }
    fi

    # A cell that got another PHP would pass while testing nothing it claims to.
    version="$(PHP_SERIES="$series" PHP_TS="$ts" "$bin/php" -n -r '
        $ts = PHP_ZTS ? "zts" : "nts";
        if (PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION !== getenv("PHP_SERIES") || $ts !== getenv("PHP_TS")) {
            fwrite(STDERR, "Expected PHP ".getenv("PHP_SERIES")." ".getenv("PHP_TS").", got ".PHP_VERSION." ".$ts.PHP_EOL);
            exit(1);
        }
        echo PHP_VERSION;')"
    echo "PHP $version $ts"

    # This cell's ini folder: an empty php.ini, then the extensions built for this PHP. A second
    # scan folder is the same without AVKit.
    ini="$WORK/ini-$series-$ts"
    mkdir -p "$ini/conf.d" "$ini/conf.d-without-avkit"
    : > "$ini/php.ini"
    needed="$EXTENSIONS"
    if [[ "$ts" == zts ]]; then
        needed="$needed parallel"
    fi
    for ext in $needed; do
        build="$WORK/build-$series-$ts/$ext"
        mkdir -p "$build"
        rsync -a --exclude .git "$SOURCES/$ext/" "$build/"
        # The build's own output is kept in a file and shown only when it fails.
        (cd "$build" && "$bin/phpize" && ./configure "--enable-$ext" "--with-php-config=$bin/php-config" \
            && make -j"$CPUS") > "$build.log" 2>&1 \
            || { tail -n 60 "$build.log" >&2; echo "ext-$ext did not build for PHP $series $ts" >&2; exit 1; }
        [[ -f "$build/modules/$ext.so" ]] || { echo "ext-$ext built no module for PHP $series $ts" >&2; exit 1; }
        echo "built ext-$ext"
        echo "extension=$build/modules/$ext.so" > "$ini/conf.d/30-$ext.ini"
        if [[ "$ext" != avkit ]]; then
            cp "$ini/conf.d/30-$ext.ini" "$ini/conf.d-without-avkit/"
        fi
    done

    # on_cell <scan folder> <command>: runs it in the copy, on this cell's ini folder.
    on_cell() {
        local scan="$1"
        shift
        (cd "$SUITE" && PHPRC="$ini" PHP_INI_SCAN_DIR="$ini/$scan" "$@")
    }

    # A missing extension makes its tests skip, which would pass a cell that tested nothing.
    NEEDED="$needed" on_cell conf.d "$bin/php" -r '
        $needed = explode(" ", getenv("NEEDED"));
        $missing = array_values(array_diff($needed, get_loaded_extensions()));
        if ($missing !== []) { fwrite(STDERR, "not loaded: ".implode(", ", $missing).PHP_EOL); exit(1); }
        echo "loaded: ", implode(", ", $needed), PHP_EOL;'
    on_cell conf.d-without-avkit "$bin/php" -r 'exit(extension_loaded("avkit") ? 1 : 0);' \
        || { echo "AVKit is still loaded in the run that is meant to be without it" >&2; exit 1; }

    # One resolution per series; the other PHP of the series checks it can run what was resolved.
    if [[ "$resolved" != "$series" ]]; then
        on_cell conf.d "$bin/php" "$COMPOSER" update --prefer-stable --no-interaction --no-progress
        resolved="$series"
    else
        on_cell conf.d "$bin/php" "$COMPOSER" check-platform-reqs --no-interaction --quiet
    fi

    started=$SECONDS
    result=passed
    log="$WORK/suite-$series-$ts.log"
    # macOS has no timeout command; perl's alarm ends the PHP it becomes.
    on_cell conf.d perl -e 'alarm shift; exec @ARGV or die "cannot run $ARGV[0]: $!"' "$SUITE_LIMIT" \
        "$bin/php" -d memory_limit=128M vendor/bin/pest --ci --colors=never 2>&1 | tee "$log" || result="the suite failed"
    tests="$(sed -nE 's/^ *Tests: *(.*)$/\1/p' "$log" | tail -1)"
    took=$((SECONDS - started))

    # The toolkit widgets again, without AVKit: the empty view and the failure mail.
    widgets="not run"
    if [[ "$result" == passed ]]; then
        log="$WORK/widgets-$series-$ts.log"
        on_cell conf.d-without-avkit perl -e 'alarm shift; exec @ARGV or die "cannot run $ARGV[0]: $!"' "$SUITE_LIMIT" \
            "$bin/php" -d memory_limit=128M vendor/bin/pest --ci --colors=never tests/Feature/AppkitToolkitWidgetsTest.php 2>&1 | tee "$log" \
            || result="the toolkit widgets failed without AVKit"
        widgets="$(sed -nE 's/^ *Tests: *(.*)$/\1/p' "$log" | tail -1)"
    fi

    printf '| %s %s | %s | %s s | %s | %s | %s |\n' "$series" "$ts" "$version" "$took" "${tests:-no count printed}" "${widgets:-no count printed}" "$result" >> "$SUMMARY"
    echo "::endgroup::"
    [[ "$result" == passed ]] || { echo "PHP $series $ts: $result" >&2; exit 1; }
done
