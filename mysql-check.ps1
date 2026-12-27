$ErrorActionPreference='Stop'
$dir=Join-Path $env:TEMP ('mysql-lab-'+[guid]::NewGuid().ToString('N'))
$bin='D:/xampp/mysql/bin'
$pass=[guid]::NewGuid().ToString('N')
if(Get-NetTCPConnection -LocalPort 43841 -ErrorAction SilentlyContinue){throw 'Lab port busy'}
& "$bin/mysql_install_db.exe" "--datadir=$dir" "--password=$pass" --port=43841 --silent
if($LASTEXITCODE){throw 'lab setup failed'}
$lab=Start-Process "$bin/mysqld.exe" -ArgumentList '--no-defaults',"--datadir=$dir",'--port=43841','--bind-address=127.0.0.1','--skip-name-resolve','--innodb-buffer-pool-size=32M' -WindowStyle Hidden -PassThru
$env:MYSQL_PWD=$pass
$argsLab=@('--no-defaults','--host=127.0.0.1','--port=43841','--user=root')
try {
 Start-Sleep -Seconds 4
 if($lab.HasExited){throw 'Lab unavailable'}
 $env:DB_CONNECTION='mysql'
 $env:DB_HOST='127.0.0.1'
 $env:DB_PORT='43841'
 $env:DB_USERNAME='root'
 $env:DB_PASSWORD=$pass
 foreach($side in 'intranet','cloud'){
   $env:DB_DATABASE="qflow_$($side)_test"
   & "$bin/mysql.exe" @argsLab -e "CREATE DATABASE $($env:DB_DATABASE) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   if($LASTEXITCODE){throw 'Cannot initialize test schema'}
   php "$side/artisan" migrate --no-interaction
   if($LASTEXITCODE){throw 'Test migration failed'}
   $schema=Join-Path $PSScriptRoot "$side/deploy/qflow-$side-lab.sql"
   & "$bin/mysqldump.exe" @argsLab --skip-add-drop-table --skip-add-locks --skip-disable-keys --skip-comments --single-transaction "--result-file=$schema" $env:DB_DATABASE
   if($LASTEXITCODE){throw 'Cannot export test migrations'}
   $restore="$($env:DB_DATABASE)_restore"
   & "$bin/mysql.exe" @argsLab -e "CREATE DATABASE $restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   if($LASTEXITCODE){throw 'Test restore initialization failed'}
   Get-Content -Raw $schema | & "$bin/mysql.exe" @argsLab --batch "--database=$restore"
   if($LASTEXITCODE){throw 'Lab schema restore failed'}
   & "$bin/mysql.exe" @argsLab "--database=$restore" -e "SELECT DATABASE() as restored, COUNT(*) as migration_count FROM migrations"
   & "$bin/mysql.exe" @argsLab -e "SELECT table_schema, engine, count(*) FROM information_schema.tables WHERE table_schema='$($env:DB_DATABASE)' GROUP BY table_schema, engine"
 }
} finally {
 if(!$lab.HasExited){& "$bin/mysqladmin.exe" @argsLab shutdown}
}


