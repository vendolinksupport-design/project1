@echo off
title VendoLink ESP32 - Compile .INO to .BIN Converter
echo ============================================================
echo   VendoLink ESP32 - Compile .INO to .BIN for OTA Update
echo ============================================================
echo.

set ARDUINO_CLI="C:\Program Files\Arduino IDE\resources\app\lib\backend\resources\arduino-cli.exe"
set SKETCH_DIR="%~dp0vendolink_esp32_heartbeat"
set TEMP_BUILD_DIR="%TEMP%\vendolink_ota_build"

for /f "usebackq delims=" %%V in (`powershell -NoProfile -Command "$m = Select-String -Path '%~dp0vendolink_esp32_heartbeat\config.h' -Pattern 'FIRMWARE_VERSION\s*=\s*\"([^\"]+)\"'; if ($m) { $m.Matches[0].Groups[1].Value } else { 'unknown' }"`) do set FW_VER=%%V

set VER_DIR=%~dp0build\v%FW_VER%
set OTA_DIR=%VER_DIR%\via_ota
set USB_DIR=%VER_DIR%\via_usb

if not exist %ARDUINO_CLI% (
    echo [ERROR] Arduino CLI not found at default location.
    echo Please export binary inside Arduino IDE instead:
    echo   Menu: Sketch ^> Export Compiled Binary (Ctrl + Alt + S)
    echo.
    pause
    exit /b 1
)

echo Detected Firmware Version: v%FW_VER%
echo Compiling vendolink_esp32_heartbeat.ino ...
echo Please wait 10-40 seconds...
echo.

if exist %TEMP_BUILD_DIR% rmdir /s /q %TEMP_BUILD_DIR%
mkdir %TEMP_BUILD_DIR% >nul 2>&1

%ARDUINO_CLI% compile --fqbn esp32:esp32:esp32 --output-dir %TEMP_BUILD_DIR% %SKETCH_DIR%

if %ERRORLEVEL% equ 0 (
    if not exist "%OTA_DIR%" mkdir "%OTA_DIR%"
    if not exist "%USB_DIR%" mkdir "%USB_DIR%"

    copy /Y "%TEMP_BUILD_DIR%\vendolink_esp32_heartbeat.ino.bin" "%OTA_DIR%\vendolink_esp32_v%FW_VER%.bin" >nul
    copy /Y "%TEMP_BUILD_DIR%\vendolink_esp32_heartbeat.ino.bin" "%USB_DIR%\vendolink_esp32_v%FW_VER%.bin" >nul
    copy /Y "%TEMP_BUILD_DIR%\vendolink_esp32_heartbeat.ino.bootloader.bin" "%USB_DIR%\bootloader.bin" >nul
    copy /Y "%TEMP_BUILD_DIR%\vendolink_esp32_heartbeat.ino.partitions.bin" "%USB_DIR%\partitions.bin" >nul
    copy /Y "%TEMP_BUILD_DIR%\vendolink_esp32_heartbeat.ino.merged.bin" "%USB_DIR%\vendolink_esp32_v%FW_VER%.merged.bin" >nul
    rmdir /s /q %TEMP_BUILD_DIR% >nul 2>&1

    echo.
    echo ============================================================
    echo   [SUCCESS] Your v%FW_VER% .BIN files are organized and ready!
    echo ============================================================
    echo OTA File: %OTA_DIR%\vendolink_esp32_v%FW_VER%.bin
    echo USB Dir:  %USB_DIR%\
    echo.
    echo You can now upload the OTA .BIN file in Admin:
    echo   http://localhost/vendolink_claude_v1/admin/ota/
    echo ============================================================
    echo.
    explorer "%VER_DIR%"
) else (
    if exist %TEMP_BUILD_DIR% rmdir /s /q %TEMP_BUILD_DIR% >nul 2>&1
    echo.
    echo [ERROR] Compilation failed. Please check the error messages above.
)

pause
