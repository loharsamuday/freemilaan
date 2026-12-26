@echo off
setlocal enabledelayedexpansion

echo ========================================================
echo  FreeMilaan Safe Git-to-GitHub-to-InfinityFree Deploy
echo ========================================================
echo.

cd /d "%~dp0.."

where git >nul 2>nul
if errorlevel 1 (
    echo [ERROR] Git is not installed or not in PATH.
    exit /b 1
)

if not exist ".git" (
    echo [ERROR] Git repository is not initialized yet.
    echo Run the Git Setup Guide commands first:
    echo   git init
    echo   git add .
    echo   git commit -m "Initial project setup"
    echo   git branch -M main
    echo   git remote add origin YOUR_GITHUB_REPOSITORY_URL
    echo   git push -u origin main
    exit /b 1
)

for /f "delims=" %%b in ('git rev-parse --abbrev-ref HEAD') do set BRANCH=%%b
echo Current branch: %BRANCH%

if /I not "%BRANCH%"=="main" (
    echo [WARNING] You are NOT on the production branch "main".
    echo Switch first with: git checkout main
    exit /b 1
)

echo.
echo [1/4] Checking working tree status...
git status --short

for /f "delims=" %%s in ('git status --porcelain') do (
    echo.
    echo [ERROR] You have uncommitted changes. Commit them before deploying:
    echo   git add .
    echo   git commit -m "Describe your update"
    exit /b 1
)

echo.
echo [2/4] Running local PHP syntax checks and creating release backup...
set PHP_BIN=php
if exist "C:\xampp\php\php.exe" set PHP_BIN=C:\xampp\php\php.exe
"%PHP_BIN%" scripts\deploy_check.php
if errorlevel 1 (
    echo [ERROR] Pre-deployment check failed. Fix errors above before pushing.
    exit /b 1
)

echo.
echo [3/4] Checking Git remote "origin"...
git remote get-url origin >nul 2>nul
if errorlevel 1 (
    echo [ERROR] Remote "origin" is not configured yet.
    echo Add it with: git remote add origin YOUR_GITHUB_REPOSITORY_URL
    exit /b 1
)

echo.
set /p CONFIRM="Push branch 'main' to GitHub and trigger InfinityFree deployment? (y/N): "
if /I not "%CONFIRM%"=="y" (
    echo Cancelled by user.
    exit /b 0
)

echo.
echo [4/4] Pushing committed changes to origin/main (no force push)...
git push origin main
if errorlevel 1 (
    echo [ERROR] git push failed. Check your GitHub authentication or pull remote changes first.
    exit /b 1
)

echo.
echo [SUCCESS] Code pushed to GitHub.
echo Open GitHub Actions tab to monitor the automatic InfinityFree FTPS deployment!
endlocal
