<?php
require_once '../includes/config.php';

$backup_dir = __DIR__ . '/../backups/';
if (!file_exists($backup_dir)) {
    mkdir($backup_dir, 0755, true);
}

$backup_file = $backup_dir . 'backup_' . date('Y-m-d_H-i-s') . '.sql.gz';

$db_host = DB_HOST;
$db_user = DB_USER;
$db_pass = DB_PASS;
$db_name = DB_NAME;

// Create backup
$command = "mysqldump --host={$db_host} --user={$db_user} --password={$db_pass} 
           {$db_name} | gzip > {$backup_file}";

system($command);

// Delete backups older than 7 days
$files = glob($backup_dir . 'backup_*.sql.gz');
foreach ($files as $file) {
    if (filemtime($file) < time() - (7 * 24 * 60 * 60)) {
        unlink($file);
    }
}

echo "Backup completed: " . basename($backup_file);
?>