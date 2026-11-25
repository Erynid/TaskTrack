@echo off
title TaskTrack - WhatsApp Gateway & Cloudflare Tunnel
color 0b

echo =====================================================================
echo  TaskTrack: WhatsApp Gateway ^& Cloudflare Tunnel Runner
echo =====================================================================
echo.

:: 1. Cek apakah Node.js di Laragon tersedia
set NODE_EXE="C:\laragon\bin\nodejs\node-v22\node.exe"
if not exist %NODE_EXE% (
    where node >nul 2>nul
    if %ERRORLEVEL% equ 0 (
        set NODE_EXE=node
    ) else (
        echo [ERROR] Node.js tidak ditemukan di Laragon atau PATH sistem.
        pause
        exit /b 1
    )
)

:: 2. Jalankan server WhatsApp jika port 2785 belum aktif
netstat -ano | findstr ":2785 " | findstr "LISTENING" >nul
if %ERRORLEVEL% neq 0 (
    echo [INFO] Menyalakan WhatsApp Gateway di latar belakang (port 2785)...
    start "TaskTrack WhatsApp Gateway" /min %NODE_EXE% "%~dp0whatsapp-gateway\server.js"
    timeout /t 3 /nobreak >nul
) else (
    echo [INFO] WhatsApp Gateway (port 2785) sudah aktif dan berjalan.
)

echo.
echo =====================================================================
echo  Membuka Cloudflare Tunnel ke Internet...
echo =====================================================================
echo  Tunggu beberapa detik hingga muncul URL publik berakhiran:
echo  --^> https://xxxx.trycloudflare.com
echo.
echo  Salin URL tersebut dan tempelkan ke file .env di hosting InfinityFree:
echo  OPENWA_BASE_URL=https://xxxx.trycloudflare.com
echo.
echo  (Tekan Ctrl+C untuk menutup tunnel saat Anda selesai menggunakan)
echo =====================================================================
echo.

"%~dp0whatsapp-gateway\bin\cloudflared.exe" tunnel --url http://localhost:2785

pause
