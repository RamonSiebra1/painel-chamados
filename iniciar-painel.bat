@echo off
REM Inicia o Painel de Chamados localmente (duplo clique)
cd /d "%~dp0"
start "" http://localhost:8000
"C:\xampp\php\php.exe" -S localhost:8000 -t public
