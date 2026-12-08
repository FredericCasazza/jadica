-- Exécuté une seule fois, à la création du volume de données.
-- Donne aussi à l'utilisateur jadica les droits sur la base de test (jadica_test), utilisée par PHPUnit.
GRANT ALL PRIVILEGES ON `jadica%`.* TO 'jadica'@'%';
FLUSH PRIVILEGES;
