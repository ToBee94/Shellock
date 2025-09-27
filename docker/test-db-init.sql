-- Grant all privileges to test user for test databases
GRANT ALL PRIVILEGES ON `ssh_test%`.* TO 'ssh_test'@'%';
CREATE DATABASE IF NOT EXISTS `ssh_test_test`;
GRANT ALL PRIVILEGES ON `ssh_test_test`.* TO 'ssh_test'@'%';
FLUSH PRIVILEGES;