# Run from this checkout with the Windows account used for ZIKI development.
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path -LiteralPath "$PSScriptRoot\..\..").Path
$owner = (Get-Acl -LiteralPath "$root\AGENTS.md").Owner
$current = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
foreach ($folder in @('storage\sessions','backend\config','storage\incoming','storage\uploads','storage\trash','storage\broadcast')) {
    $directory = Join-Path $root $folder
    if (!(Test-Path -LiteralPath $directory)) {
        New-Item -ItemType Directory -Path $directory | Out-Null
    }
    $item = Get-Item -LiteralPath $directory
    if (!$item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint)) {
        throw 'Expected a project directory without links.'
    }
    $acl = Get-Acl -LiteralPath $directory
    $acl.SetAccessRuleProtection($true, $false)
    foreach ($user in @($current, $owner, 'BUILTIN\Administrators', 'NT AUTHORITY\SYSTEM')) {
        $rule = [System.Security.AccessControl.FileSystemAccessRule]::new(
            $user, 'FullControl', 'ContainerInherit,ObjectInherit', 'None', 'Allow'
        )
        $acl.SetAccessRule($rule)
    }
    Set-Acl -LiteralPath $directory -AclObject $acl
}
Write-Output 'Protected ZIKI configuration and session directories.'
