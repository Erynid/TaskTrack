@echo off
title TaskTrack WhatsApp Gateway
cd /d "%~dp0whatsapp-gateway"
echo ========================================================
echo  Menjalankan TaskTrack WhatsApp Gateway di Port 2785
echo ========================================================
"C:\laragon\bin\nodejs\node-v22\node.exe" server.js
pause
