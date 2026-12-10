@echo off
cd /d "D:\Project TSA\ERP TSA"
powershell -Command "Start-Process php -ArgumentList 'artisan serve' -WindowStyle Hidden"
echo ERP berjalan di http://localhost:8000
timeout /t 3