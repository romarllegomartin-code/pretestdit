-- Computer-Based Pre-Test database (MySQL / MariaDB).
-- The website runs this file automatically on first use. No manual import is needed.

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS students (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(120) NOT NULL,
  username VARCHAR(30) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS questions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  question_text TEXT NOT NULL,
  option_a VARCHAR(500) NOT NULL,
  option_b VARCHAR(500) NOT NULL,
  option_c VARCHAR(500) NOT NULL,
  option_d VARCHAR(500) NOT NULL,
  correct_answer CHAR(1) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  attempt_no TINYINT UNSIGNED NOT NULL,
  status VARCHAR(15) NOT NULL DEFAULT 'in_progress',
  submit_type VARCHAR(10) NULL,
  started_at INT UNSIGNED NOT NULL,
  deadline INT UNSIGNED NOT NULL,
  submitted_at INT UNSIGNED NULL,
  exam_snapshot MEDIUMTEXT NOT NULL,
  answers TEXT NOT NULL,
  score INT UNSIGNED NULL,
  total INT UNSIGNED NOT NULL,
  score_override INT UNSIGNED NULL,
  remarks_override VARCHAR(100) NULL,
  UNIQUE KEY one_attempt_number (student_id, attempt_no),
  CONSTRAINT fk_attempt_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reports (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  passing_percent INT UNSIGNED NOT NULL,
  created_at INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS report_rows (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  report_id INT UNSIGNED NOT NULL,
  row_no INT UNSIGNED NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  username VARCHAR(30) NOT NULL,
  attempt1 VARCHAR(20) NOT NULL,
  attempt2 VARCHAR(20) NOT NULL,
  final_score VARCHAR(20) NOT NULL,
  percentage DECIMAL(5,2) NOT NULL,
  remarks VARCHAR(100) NOT NULL,
  CONSTRAINT fk_row_report FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  setting_name VARCHAR(50) NOT NULL PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO admins (username, password_hash) VALUES
('cbaadmin', '$2y$10$OggiROgOcJXh7GaH1w9Od.rI/Brah56WL.ZtiljUqFYqbMaUAB7WG');

INSERT IGNORE INTO questions (id, question_text, option_a, option_b, option_c, option_d, correct_answer) VALUES
(1, 'What is computer literacy?', 'The ability to repair all computer components', 'The knowledge and skills needed to use computers effectively', 'The ability to play computer games', 'The process of manufacturing computers', 'B'),
(2, 'Which of the following is the main purpose of a computer?', 'To accept, process, store, and produce information', 'To display electricity', 'To replace all human activities', 'To connect only to printers', 'A'),
(3, 'Which term refers to raw facts and figures?', 'Information', 'Software', 'Data', 'Hardware', 'C'),
(4, 'Which of the following is an example of an operating system?', 'Microsoft Word', 'Microsoft Windows', 'Microsoft Excel', 'Google Chrome', 'B'),
(5, 'What is the worldwide network of connected computers called?', 'Intranet', 'Bluetooth', 'Internet', 'Desktop', 'C'),
(6, 'What should you do before shutting down a computer?', 'Remove the keyboard', 'Save your work and close applications', 'Unplug the power cable immediately', 'Turn off the monitor only', 'B'),
(7, 'Which button is commonly used to turn on a desktop computer?', 'Reset button', 'Power button', 'Volume button', 'Print button', 'B'),
(8, 'Why should you avoid eating or drinking near a computer?', 'It makes the computer slower', 'It may damage computer components', 'It changes the screen resolution', 'It deletes computer files', 'B'),
(9, 'Which device protects a computer from sudden power interruptions and provides temporary backup power?', 'Scanner', 'UPS', 'Mouse', 'Printer', 'B'),
(10, 'What is the proper way to shut down a computer?', 'Pull the power cable', 'Press the keyboard repeatedly', 'Use the operating system''s Shut down command', 'Remove the RAM', 'C'),
(11, 'Which computer part displays text, images, and videos?', 'Keyboard', 'Monitor', 'Mouse', 'CPU', 'B'),
(12, 'Which device is used to enter letters and numbers into a computer?', 'Monitor', 'Printer', 'Keyboard', 'Speaker', 'C'),
(13, 'Which device is used to point, click, and select items?', 'Mouse', 'Scanner', 'Speaker', 'Projector', 'A'),
(14, 'What is the main circuit board of a computer called?', 'Hard disk', 'Motherboard', 'Power cable', 'Monitor', 'B'),
(15, 'Which component is known as the brain of the computer?', 'RAM', 'CPU', 'Keyboard', 'Printer', 'B'),
(16, 'Which computer component temporarily stores data used by running programs?', 'RAM', 'SSD', 'DVD', 'Flash drive', 'A'),
(17, 'Which device produces printed documents?', 'Scanner', 'Monitor', 'Printer', 'Webcam', 'C'),
(18, 'Which of the following is an example of a storage device?', 'Speaker', 'USB flash drive', 'Mouse', 'Microphone', 'B'),
(19, 'What is computer hardware?', 'Computer programs', 'Physical components of a computer', 'Internet websites', 'Operating instructions only', 'B'),
(20, 'What is computer software?', 'Physical computer parts', 'Electronic wires', 'Programs and instructions used by a computer', 'Computer furniture', 'C'),
(21, 'Which of the following is application software?', 'Microsoft Word', 'Motherboard', 'RAM', 'Power Supply Unit', 'A'),
(22, 'Which of the following is system software?', 'Microsoft PowerPoint', 'Microsoft Excel', 'Windows 11', 'Adobe Photoshop', 'C'),
(23, 'Which software is designed to protect a computer from viruses and other malware?', 'Antivirus software', 'Word processor', 'Presentation software', 'Spreadsheet software', 'A'),
(24, 'Which of the following is an example of hardware?', 'Microsoft Excel', 'Google Chrome', 'Keyboard', 'Windows', 'C'),
(25, 'What is keyboarding?', 'Repairing computer parts', 'Entering information using a keyboard', 'Printing documents', 'Installing an operating system', 'B'),
(26, 'Which key creates a blank space between words?', 'Enter', 'Shift', 'Spacebar', 'Backspace', 'C'),
(27, 'Which key deletes the character to the left of the cursor?', 'Delete', 'Backspace', 'Caps Lock', 'Tab', 'B'),
(28, 'Which key is used to type uppercase letters continuously when activated?', 'Caps Lock', 'Esc', 'Enter', 'Spacebar', 'A'),
(29, 'Which keys are considered the left-hand home row keys?', 'Q, W, E, R', 'A, S, D, F', 'Z, X, C, V', 'T, Y, U, I', 'B'),
(30, 'Which key moves the cursor to a new line in most text editors?', 'Shift', 'Enter', 'Ctrl', 'Alt', 'B'),
(31, 'What is the keyboard shortcut for copying selected text or files?', 'Ctrl + X', 'Ctrl + V', 'Ctrl + C', 'Ctrl + Z', 'C'),
(32, 'What is the keyboard shortcut for pasting copied content?', 'Ctrl + P', 'Ctrl + V', 'Ctrl + A', 'Ctrl + S', 'B'),
(33, 'Which keyboard shortcut is used to save a document?', 'Ctrl + S', 'Ctrl + D', 'Ctrl + F', 'Ctrl + E', 'A'),
(34, 'What does Ctrl + Z do?', 'Redo', 'Undo', 'Print', 'Select All', 'B'),
(35, 'Which shortcut selects all text or items in a document?', 'Ctrl + C', 'Ctrl + A', 'Ctrl + N', 'Ctrl + O', 'B'),
(36, 'What is the main purpose of Microsoft Word?', 'Creating spreadsheets', 'Creating presentations', 'Creating and editing text documents', 'Browsing websites', 'C'),
(37, 'Which MS Word tab contains the Bold, Italic, and Underline commands?', 'Insert', 'Home', 'Review', 'View', 'B'),
(38, 'Which alignment makes text evenly aligned along both the left and right margins?', 'Left', 'Center', 'Right', 'Justify', 'D'),
(39, 'Which MS Word command is used to add an image to a document?', 'Insert Pictures', 'Page Color', 'Word Count', 'Find', 'A'),
(40, 'What is the commonly used file extension for modern Microsoft Word documents?', '.xlsx', '.pptx', '.docx', '.mp3', 'C'),
(41, 'What is Microsoft Excel primarily used for?', 'Creating spreadsheets and performing calculations', 'Editing videos', 'Playing music', 'Creating computer games', 'A'),
(42, 'In Excel, what is the intersection of a row and a column called?', 'Workbook', 'Worksheet', 'Cell', 'Ribbon', 'C'),
(43, 'Which symbol usually begins a formula in Microsoft Excel?', '#', '@', '=', '%', 'C'),
(44, 'Which Excel function is used to add a range of numbers?', 'AVERAGE', 'SUM', 'MAX', 'COUNT', 'B'),
(45, 'Which Excel function calculates the average of a group of numbers?', 'MIN', 'COUNT', 'AVERAGE', 'SUM', 'C'),
(46, 'What is Microsoft PowerPoint used for?', 'Creating presentations', 'Managing computer hardware', 'Writing computer programs only', 'Scanning documents', 'A'),
(47, 'What is a single page in a PowerPoint presentation called?', 'Workbook', 'Worksheet', 'Slide', 'Document', 'C'),
(48, 'Which PowerPoint shortcut inserts a new slide?', 'Ctrl + M', 'Ctrl + S', 'Ctrl + P', 'Ctrl + X', 'A'),
(49, 'Which key starts a PowerPoint slideshow from the beginning?', 'F1', 'F5', 'F2', 'Esc', 'B'),
(50, 'What is the purpose of slide transitions in PowerPoint?', 'To calculate numbers', 'To create effects when moving between slides', 'To check spelling only', 'To delete pictures', 'B');

INSERT IGNORE INTO settings (setting_name, setting_value) VALUES
('passing_percent', '75'),
('installed', '1');
