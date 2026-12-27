$ErrorActionPreference='Stop'
foreach($app in 'cloud','intranet'){
 $entry=if($app -eq 'cloud'){'cloud'}else{'staff'}
 $dest="$PSScriptRoot/$app/frontend"
 New-Item -ItemType Directory -Force $dest | Out-Null
 foreach($f in 'api.ts','base.css','vite.config.mjs','postcss.config.cjs','tsconfig.json','package.json','package-lock.json',"$entry.tsx","$entry.css"){
  Copy-Item "$PSScriptRoot/prototype/$f" $dest -Force
 }
 (Get-Content "$PSScriptRoot/prototype/main.tsx" -Raw).Replace('./staff',"./$entry") | Set-Content "$dest/main.tsx" -Encoding utf8NoBOM
 if($app -eq 'intranet'){Copy-Item "$PSScriptRoot/prototype/account.tsx" $dest -Force; Copy-Item "$PSScriptRoot/prototype/capacity*.ts" $dest -Force}
 Push-Location $dest
 try{
   if(!(Test-Path node_modules)){npm ci --offline --no-audit --no-fund}
   npm run build
   if($LASTEXITCODE){throw 'Build failed'}
   New-Item -ItemType Directory -Force ../public/ui | Out-Null
   Copy-Item dist/* ../public/ui/ -Recurse -Force
 }finally{Pop-Location}
}




