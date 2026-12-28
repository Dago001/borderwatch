CREATE DATABASE IF NOT EXISTS `borderwatch`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE DATABASE IF NOT EXISTS `borderwatch_test`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

GRANT ALL PRIVILEGES ON `borderwatch`.* TO 'borderwatch_app'@'%';
GRANT ALL PRIVILEGES ON `borderwatch_test`.* TO 'borderwatch_app'@'%';
FLUSH PRIVILEGES;
