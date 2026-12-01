COMPUTER-BASED PRE-TEST - West Central College of Arts and Science Inc.

SETUP (server computer)
1. Install XAMPP.
2. Extract this ZIP and copy the "cba" folder into C:\xampp\htdocs\
   so that you have C:\xampp\htdocs\cba\index.html
3. Open the XAMPP Control Panel. Start Apache and MySQL.
4. Open http://localhost/cba/ in a browser.
   The database "cba_pretest", its tables, the admin account and the 50 questions
   are created automatically. No SQL import is needed.
5. Check: http://localhost/cba/private/database.sql must show "Forbidden".
   If it shows the file, students could read the answers. Set "AllowOverride All"
   for htdocs in Apache's httpd.conf, then restart Apache.

Do NOT double-click index.html. PHP and MySQL only work through http://

ADMIN SIGN IN
Username: cbaadmin
Password: cbawccas2014

OTHER COMPUTERS (same school network / Wi-Fi)
1. On the server, open Command Prompt, type ipconfig, and note the IPv4 Address
   (example: 192.168.1.10).
2. On the student computer, open http://192.168.1.10/cba/
3. If it does not load, allow "Apache HTTP Server" in Windows Firewall
   (Private network).
Keep the server on, with Apache and MySQL running, during the exam.
Access from home over the internet needs web hosting with PHP and MySQL.
Use HTTPS there and set a database password in private\config.php.
On a shared network, also set a MySQL root password and update config.php.

RULES BUILT INTO THE SYSTEM
- 2 attempts per account. An attempt is used as soon as the test starts.
- 1 hour per attempt, timed by the server. Refreshing, signing out or closing the
  browser does not pause or reset it. Use "Resume the Pre-Test" to continue.
- Answers save as they are clicked. At time up they are submitted automatically.
  If the browser is closed, the saved answers are recorded the next time a
  student or the admin opens their dashboard or results.
- A 20-second allowance covers slow networks when time runs out.
- Passing mark: 75% (changeable under Edit Scores).
- Final score = the higher of the two attempts.

SETTINGS (private\config.php)
MySQL port, user and password; exam length; number of attempts (the screen text
and the report columns are written for 2); time zone.

TROUBLESHOOTING
- "Database error": start MySQL in XAMPP. If it uses port 3307, change DB_PORT.
  If your root account has a password, enter it in DB_PASS.
- MySQL will not start: another MySQL service may be using port 3306.
- Details of errors: XAMPP Control Panel > Apache > Logs > error.log

BACKUP
phpMyAdmin (http://localhost/phpmyadmin) > cba_pretest > Export.
To start over, drop the cba_pretest database. THIS ERASES ALL STUDENTS AND SCORES.
Editing private\database.sql does not change an already installed database.
