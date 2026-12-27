**สถานะล่าสุด** ยกเลิกข้อมูลจำลองในหน้าบริการแล้ว ดู REAL_DATA.md ในโฟลเดอร์ docs คำแนะนำการสาธิตเดิมด้านล่างใช้สำหรับประวัติการพัฒนาเท่านั้น

# pdhqflow / intranet
Local XAMPP lab. PHP 8.2, Laravel 12, Composer, Node 22. Apache path /pdhqflow/intranet/public/. Source in app, routes, database/migrations and frontend. Each app needs its own .env, APP_KEY, database/database.sqlite and cookie name. Share only the random LOCAL_BRIDGE_KEY on loopback. After composer install run php artisan key:generate on a fresh install only, then php artisan migrate on an empty local SQLite file. Run php artisan db:seed --class=DemoQueueSeeder, php artisan staff:init (only on an empty account store) and php artisan flow:sync.
Run php vendor/bin/phpunit. See DESIGN.md for UI build and SECURITY.md for limits. deploy/target.env.example is deliberately locked and cannot boot.


