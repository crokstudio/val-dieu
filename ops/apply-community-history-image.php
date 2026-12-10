<?php

// Invoke through Craft's exec command, after backing up the current installation.
// This applies only this migration, never the older content initialization migrations.
use craft\contentmigrations\m261210_000000_add_community_history_image as CommunityImageMigration;

require_once CRAFT_BASE_PATH . '/migrations/m261210_000000_add_community_history_image.php';
$migrator = Craft::$app->getContentMigrator();
$name = 'm261210_000000_add_community_history_image';
if (array_key_exists($name, $migrator->getMigrationHistory())) {
    echo "Community image migration already recorded.\n";
    return true;
}
try {
    $migrator->migrateUp(new CommunityImageMigration());
} catch (\Throwable $exception) {
    // Discard pending YAML writes if Craft rolled the database transaction back.
    Craft::$app->getProjectConfig()->reset();
    throw $exception;
}
echo "Community image field added; existing content retained.\n";
return true;
