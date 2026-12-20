@echo off
title VendoLink ESP32 - Flash via USB
echo ============================================================
echo   VendoLink ESP32 - Flash Firmware via USB
echo ============================================================
echo.

set ARDUINO_CLI="C:\Program Files\Arduino IDE\resources\app\lib\backend\resources\arduino-cli.exe"
set SKETCH_DIR="%~dp0vendolink_esp32_heartbeat"
set BUILD_ROOT=%~dp0build

if not exist %ARDUINO_CLI% (
    echo [ERROR] Arduino CLI not found at default location:
    echo   %ARDUINO_CLI%
    echo Please upload directly from Arduino IDE instead.
    echo.
    pause
    exit /b 1
)

echo Detecting connected boards / COM ports...
echo ------------------------------------------------------------
%ARDUINO_CLI% board list
echo ------------------------------------------------------------
echo.

set /p COM_PORT="Enter ESP32 COM port (e.g. COM3): "
if "%COM_PORT%"=="" (
    echo [ERROR] No COM port entered.
    pause
    exit /b 1
)

echo.
echo Choose USB flash method:
echo   [1] Compile and upload vendolink_esp32_heartbeat.ino via USB
echo   [2] Flash pre-built via_usb .merged.bin via USB
echo.
set /p MODE="Select option (1 or 2): "

if "%MODE%"=="1" goto FLASH_INO
if "%MODE%"=="2" goto FLASH_MERGED

echo [ERROR] Invalid selection.
pause
exit /b 1

:FLASH_INO
echo.
echo Compiling and uploading %SKETCH_DIR% to %COM_PORT% ...
echo Please wait 15-45 seconds...
echo.
%ARDUINO_CLI% compile --upload --fqbn esp32:esp32:esp32 -p %COM_PORT% %SKETCH_DIR%
goto CHECK_RESULT

:FLASH_MERGED
echo.
echo Available USB firmware versions in %BUILD_ROOT%:
for /d %%D in ("%BUILD_ROOT%\v*") do (
    if exist "%%~fD\via_usb\*.merged.bin" echo   - %%~nxD
)
echo.
set /p VER="Enter version folder to flash (e.g. v3.5.0): "
set MERGED_BIN=%BUILD_ROOT%\%VER%\via_usb\vendolink_esp32_%VER%.merged.bin

if not exist "%MERGED_BIN%" (
    echo [ERROR] Merged USB binary not found:
    echo   %MERGED_BIN%
    echo.
    pause
    exit /b 1
)

echo.
echo Flashing %MERGED_BIN% to %COM_PORT% ...
%ARDUINO_CLI% upload --fqbn esp32:esp32:esp32 -p %COM_PORT% --input-file "%MERGED_BIN%"

:CHECK_RESULT
if %ERRORLEVEL% equ 0 (
    echo.
    echo ============================================================
    echo   [SUCCESS] ESP32 flashed via USB on %COM_PORT%!
    echo ============================================================
) else (
    echo.
    echo ============================================================
    echo   [ERROR] USB flash failed. Hold BOOT button if needed and retry.
    echo ============================================================
)

echo.
pause
