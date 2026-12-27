@echo off
cd /d "%~dp0intranet"
D:\xampp\php\php.exe artisan db:seed --class=DemoQueueSeeder
echo Sign in using your staff username and password at http://localhost/pdhqflow/
pause
