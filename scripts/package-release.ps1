param(
    [string]$Version = '',
    [string]$Revision = 'HEAD',
    [string]$OutputDirectory = (Join-Path $PSScriptRoot '../dist'),
    [switch]$AllowDirty
)
$ErrorActionPreference = 'Stop'
Push-Location (Split-Path $PSScriptRoot -Parent)
try {
    if (!(Test-Path -LiteralPath 'VERSION')) { throw 'VERSION file missing' }
    $fileVersion = (Get-Content -LiteralPath 'VERSION' -Raw).Trim()
    if ($fileVersion -notmatch '^\d+\.\d+\.\d+$') { throw 'VERSION must contain x.y.z' }
    if ([string]::IsNullOrWhiteSpace($Version)) { $Version = $fileVersion }
    if ($Version -notmatch '^\d+\.\d+\.\d+$') { throw 'Version must be x.y.z' }
    if ($Version -ne $fileVersion) { throw ('Version ' + $Version + ' does not match VERSION ' + $fileVersion) }
    if (!$AllowDirty) {
        $dirty = @(git status --porcelain)
        if ($LASTEXITCODE -ne 0) { throw 'Cannot read git status' }
        if ($dirty.Count -gt 0) { throw 'Working tree is not clean; commit changes or pass -AllowDirty for local packaging only' }
    }
    $commit = @(git rev-parse --verify ($Revision + '^{commit}') 2>$null)
    if ($LASTEXITCODE -ne 0 -or $commit.Count -eq 0) { throw ('Cannot resolve revision: ' + $Revision) }
    $commit = $commit[0].Trim()
    $tagRef = 'refs/tags/v' + $Version + '^{commit}'
    $tagCommit = @(git rev-parse --verify --quiet $tagRef 2>$null)
    if ($LASTEXITCODE -ne 0 -or $tagCommit.Count -eq 0) { throw ('Missing release tag: v' + $Version) }
    $tagCommit = $tagCommit[0].Trim()
    if ($tagCommit -ne $commit) { throw ('Tag v' + $Version + ' does not point to revision ' + $Revision) }
    $releaseNotes = 'docs/releases/v' + $Version + '.md'
    if (!(Test-Path -LiteralPath $releaseNotes)) { throw ('Missing release notes: ' + $releaseNotes) }
    $readmeTitle = Get-Content -LiteralPath 'README.md' -TotalCount 1
    if ($readmeTitle -notmatch ('v' + [regex]::Escape($Version) + '(?:\s|$)')) { throw ('README title does not reference v' + $Version) }
    New-Item -ItemType Directory -Path $OutputDirectory -Force | Out-Null
    $output = (Resolve-Path -LiteralPath $OutputDirectory).Path
    $name = 'BlueLotus_XSSReceiver_PRO-v' + $Version
    $zip = Join-Path $output ($name + '.zip')
    if (Test-Path -LiteralPath $zip) { throw 'Refusing to overwrite an existing package' }
    $phpFiles = @(git ls-tree --name-only $commit | Where-Object { $_ -match '^[^/]+\.php$' -and $_ -ne 'config.php' })
    if ($LASTEXITCODE -ne 0) { throw 'Cannot inspect revision' }
    $paths = @('app','PHPMailer','static','template','myjs','docs','README.md','LICENSE','.htaccess','robots.txt','favicon.ico','data/.htaccess','data/index.html','VERSION','CHANGELOG.md') + $phpFiles
    git archive --format=zip ('--prefix=' + $name + '/') -o $zip $commit -- @paths
    if ($LASTEXITCODE -ne 0) { throw 'git archive failed' }
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $archive = [IO.Compression.ZipFile]::OpenRead($zip)
    try {
        foreach ($entry in $archive.Entries) {
            $relative = $entry.FullName.Substring(($name + '/').Length)
            if ($relative -match '^(config\.php|\.git/|\.claude/|tests/|scripts/|sessions/|\.playwright-mcp/)' -or
                ($relative -like 'data/*' -and $relative -notin @('data/','data/.htaccess','data/index.html'))) {
                throw ('Unexpected package entry: ' + $relative)
            }
        }
        if (!$archive.GetEntry($name + '/config-sample.php') -or !$archive.GetEntry($name + '/app/Storage/RecordId.php') -or !$archive.GetEntry($name + '/VERSION')) { throw 'Required runtime file missing' }
        Write-Output ('Verified deployment archive entries: ' + $archive.Entries.Count)
    } finally { $archive.Dispose() }
    $checksum = (Get-FileHash -LiteralPath $zip -Algorithm SHA256).Hash.ToLowerInvariant() + '  ' + $name + '.zip'
    [IO.File]::WriteAllText((Join-Path $output 'SHA256SUMS.txt'), $checksum + "`n", [Text.UTF8Encoding]::new($false))
    Write-Output $zip
} finally { Pop-Location }
