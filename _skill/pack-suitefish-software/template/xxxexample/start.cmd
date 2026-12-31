@echo off
rem Example of a program that keeps its data the right way. Replace it with your own.
setlocal
rem 1. The folder of THIS file. Never the current folder, which can be any other.
set "HERE=%~dp0"

rem 2. Create what is missing. The user may have deleted it.
for %%F in (__Config __Persistent __Output) do if not exist "%HERE%%%F\" mkdir "%HERE%%%F"

rem 3. Defaults first, then the settings of the user. So new settings of a new
rem    version work for people who have had this software for years.
for %%F in ("%HERE%settings.default.ini" "%HERE%__Config\settings.ini") do (
    if exist "%%~F" for /f "usebackq eol=; tokens=1* delims==" %%A in ("%%~F") do set "SET_%%A=%%B"
)

rem 4. Data of the program. Write a new file first, then replace the old one.
set "COUNT=0"
if exist "%HERE%__Persistent\starts.txt" set /p COUNT=<"%HERE%__Persistent\starts.txt"
set /a COUNT+=1
>"%HERE%__Persistent\starts.txt.new" echo %COUNT%
move /y "%HERE%__Persistent\starts.txt.new" "%HERE%__Persistent\starts.txt" >nul

echo %SET_greeting%! This program was started %COUNT% time(s).
if not "%~1"=="/quiet" pause
exit /b 0
