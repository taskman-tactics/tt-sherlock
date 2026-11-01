# Starts saseq/discord-mcp with Discord credentials from .env
$ErrorActionPreference = 'Stop'

$envFile = Join-Path $PSScriptRoot '.env'
if (-not (Test-Path $envFile)) {
    throw "Missing .env at $envFile"
}

$dotenv = @{}
Get-Content $envFile | ForEach-Object {
    $line = $_.Trim()
    if ($line -eq '' -or $line.StartsWith('#')) { return }
    $eq = $line.IndexOf('=')
    if ($eq -lt 1) { return }
    $key = $line.Substring(0, $eq).Trim()
    $value = $line.Substring($eq + 1).Trim()
    if (
        ($value.StartsWith('"') -and $value.EndsWith('"')) -or
        ($value.StartsWith("'") -and $value.EndsWith("'"))
    ) {
        $value = $value.Substring(1, $value.Length - 2)
    }
    $dotenv[$key] = $value
}

if (-not $dotenv['DISCORD_TOKEN']) {
    throw 'DISCORD_TOKEN is missing or empty in .env'
}
if (-not $dotenv['TASKMAN_TACTICS_GUILD_ID']) {
    throw 'TASKMAN_TACTICS_GUILD_ID is missing or empty in .env'
}

$env:DISCORD_TOKEN = $dotenv['DISCORD_TOKEN']
$env:DISCORD_GUILD_ID = $dotenv['TASKMAN_TACTICS_GUILD_ID']
$env:SPRING_PROFILES_ACTIVE = 'http'

docker run -d -i `
  --name discord-mcp `
  --restart unless-stopped `
  -p 8085:8085 `
  -e SPRING_PROFILES_ACTIVE `
  -e DISCORD_TOKEN `
  -e DISCORD_GUILD_ID `
  saseq/discord-mcp:latest
