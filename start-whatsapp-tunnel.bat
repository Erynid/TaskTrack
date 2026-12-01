@echo off
title TaskTrack - WhatsApp Gateway ^& Cloudflare Tunnel
color 0b

echo =====================================================================
echo  TaskTrack: WhatsApp Gateway ^& Cloudflare Tunnel Runner
echo =====================================================================
echo.

set "NODE_EXE=C:\Program Files\nodejs\node.exe"
if exist "%NODE_EXE%" goto :check_port
set "NODE_EXE=C:\laragon\bin\nodejs\node-v22\node.exe"
if exist "%NODE_EXE%" goto :check_port
where node >nul 2>nul
if errorlevel 1 goto :no_node
set "NODE_EXE=node"
goto :check_port

:no_node
echo [ERROR] Node.js tidak ditemukan di sistem.
pause
exit /b 1

:check_port
netstat -ano | findstr ":2785 " | findstr "LISTENING" >nul
if not errorlevel 1 goto :port_ready
echo [INFO] Menyalakan WhatsApp Gateway di latar belakang ^(port 2785^)...
start "TaskTrack WhatsApp Gateway" /min "%NODE_EXE%" "%~dp0whatsapp-gateway\server.js"
timeout /t 3 /nobreak >nul
goto :start_tunnel

:port_ready
echo [INFO] WhatsApp Gateway ^(port 2785^) sudah aktif dan berjalan.

:start_tunnel
echo.
echo =====================================================================
echo  Membuka Cloudflare Tunnel ke Internet...
echo =====================================================================
echo  Alamat tetap WhatsApp Gateway Anda:
echo  --^> https://wa.tasktrack.my.id
echo.
echo  ^(Tekan Ctrl+C untuk menutup tunnel saat Anda selesai menggunakan^)
echo =====================================================================
echo.

"%~dp0whatsapp-gateway\bin\cloudflared.exe" tunnel run --url http://localhost:2785 tasktrack-wa

pause
