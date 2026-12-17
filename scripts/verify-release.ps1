param(
    [string]$Php = 'php',
    [switch]$SkipTests,
    [switch]$SkipSyntax,
    [switch]$SkipJsBuild
)
$ErrorActionPreference = 'Stop'
Push-Location (Split-Path $PSScriptRoot -Parent)
try {
    # 1. Version consistency: VERSION, README title, CHANGELOG and release notes.
    if (!(Test-Path -LiteralPath 'VERSION')) { throw 'VERSION file missing' }
    $version = (Get-Content -LiteralPath 'VERSION' -Raw).Trim()
    if ($version -notmatch '^\d+\.\d+\.\d+$') { throw 'VERSION must contain x.y.z' }
    $readmeTitle = Get-Content -LiteralPath 'README.md' -TotalCount 1
    if ($readmeTitle -notmatch ('v' + [regex]::Escape($version) + '(?:\s|$)')) {
        throw ('README title does not reference v' + $version)
    }
    $changelog = Get-Content -LiteralPath 'CHANGELOG.md' -Raw
    if ($changelog -notmatch ('(?m)^## \[' + [regex]::Escape($version) + '\] - \d{4}-\d{2}-\d{2}')) {
        throw ('CHANGELOG.md has no dated section for ' + $version)
    }
    $releaseNotes = 'docs/releases/v' + $version + '.md'
    if (!(Test-Path -LiteralPath $releaseNotes)) { throw ('Missing release notes: ' + $releaseNotes) }
    Write-Output ('Version consistency passed: v' + $version)

    # 2. Tracked files must not contain local configuration, data or build output.
    $tracked = @(git ls-files)
    if ($LASTEXITCODE -ne 0) { throw 'Cannot list tracked files' }
    $forbidden = @($tracked | Where-Object {
        $_ -eq 'config.php' -or
        $_ -match '^(dist|\.playwright-mcp|sessions)/' -or
        $_ -match '(^|/)\.env(\.|$)' -or
        ($_ -match '^data/' -and $_ -notin @('data/.htaccess', 'data/index.html') -and
            !($_ -eq 'data/forbiddenIPList.dat' -and (Get-Item -LiteralPath $_).Length -eq 0))
    })
    if ($forbidden.Count -gt 0) {
        throw ('Tracked files include local-only paths: ' + ($forbidden -join ', '))
    }
    Write-Output 'Tracked file boundary passed'

    # 3. PHP syntax checks for every tracked PHP file.
    if (!$SkipSyntax) {
        & $Php -r 'exit(PHP_VERSION_ID >= 80000 ? 0 : 1);'
        if ($LASTEXITCODE -ne 0) { throw 'PHP 8.x is required; pass -Php with its executable path' }
        $phpFiles = @(git ls-files '*.php')
        if ($LASTEXITCODE -ne 0) { throw 'Cannot list PHP files' }
        foreach ($file in $phpFiles) {
            $output = & $Php -l $file 2>&1
            if ($LASTEXITCODE -ne 0) {
                throw ('PHP syntax check failed: ' + $file + [Environment]::NewLine + ($output -join [Environment]::NewLine))
            }
        }
        Write-Output ('PHP syntax check passed: ' + $phpFiles.Count + ' files')
    }

    # 4. Runtime JS must match the maintained sources.
    if (!$SkipJsBuild) {
        node scripts/build-panel.js
        if ($LASTEXITCODE -ne 0) { throw 'Panel build failed' }
        git diff --quiet -- static/js/loadxsspanel.min.js static/js/loadjstemplate.min.js static/js/loadmyjs.min.js
        if ($LASTEXITCODE -ne 0) {
            throw 'Static JS build output is out of date; commit the rebuilt minified files'
        }
        Write-Output 'Static JS build consistency passed'
    }

    # 5. Offline regressions (PHP CLI tests + panel tests).
    if (!$SkipTests) {
        & (Join-Path $PSScriptRoot '../tests/run.ps1') -Php $Php
        Write-Output 'Offline regression suite passed'
    }

    Write-Output ('Release checks passed for v' + $version)
} finally { Pop-Location }
