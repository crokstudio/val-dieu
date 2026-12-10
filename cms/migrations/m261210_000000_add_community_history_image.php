<?php

namespace craft\contentmigrations;

use Craft;
use craft\base\Field;
use craft\db\Migration;
use craft\fieldlayoutelements\CustomField;
use craft\fields\Assets;
use craft\models\FieldLayoutTab;
use craft\models\Section;
use RuntimeException;

/** Adds one optional image without resaving entries or replacing existing layouts. */
class m261210_000000_add_community_history_image extends Migration
{
    public const HANDLE = 'communityHistoryImage';
    public const FIELD_UID = '20742b25-d5c5-4486-a4b3-e7ad9adc8cda';
    public const TAB_UID = 'afca35bc-0254-4fad-8b77-a4c7c40d6f34';
    public const ELEMENT_UID = '10f02d43-4fd8-476b-b3cd-7275febc7dad';

    public function safeUp(): bool
    {
        $config = Craft::$app->getProjectConfig();
        if ($config->areChangesPending(force: true)) {
            throw new RuntimeException('Resolve pending project configuration before adding the Community image.');
        }

        $section = Craft::$app->getEntries()->getSectionByHandle('community');
        $types = $section?->getEntryTypes() ?? [];
        if (!$section || $section->type !== Section::TYPE_SINGLE || count($types) !== 1 || $types[0]->handle !== 'community') {
            throw new RuntimeException('Expected the existing Community Single and its entry type.');
        }
        $layout = $types[0]->getFieldLayout();
        if (!$layout->id || !$layout->uid) {
            throw new RuntimeException('Community must already have a saved field layout.');
        }
        $tabsPath = 'entryTypes.' . $types[0]->uid . '.fieldLayouts.' . $layout->uid . '.tabs';
        $tabs = $config->get($tabsPath);
        $volume = Craft::$app->getVolumes()->getVolumeByHandle('contentImages');
        if (!is_array($tabs) || !$tabs || !$volume) {
            throw new RuntimeException('Existing Community tabs and Content images volume are required.');
        }

        $fields = Craft::$app->getFields();
        $field = $fields->getFieldByHandle(self::HANDLE);
        $uidField = $fields->getFieldByUid(self::FIELD_UID);
        if (($uidField && $uidField->handle !== self::HANDLE) || ($field && (
            !$field instanceof Assets || $field->uid !== self::FIELD_UID ||
            $field->maxRelations !== 1 || !$field->allowUploads || !$field->restrictFiles ||
            $field->allowedKinds !== ['image'] || $field->sources !== ['volume:' . $volume->uid]
        ))) {
            throw new RuntimeException('Conflicting Community image field; existing configuration was not replaced.');
        }

        foreach ($tabs as $tab) {
            foreach ($tab['elements'] ?? [] as $element) {
                if (($element['fieldUid'] ?? null) === self::FIELD_UID) {
                    if ($field && ($tab['uid'] ?? null) === self::TAB_UID &&
                        ($element['uid'] ?? null) === self::ELEMENT_UID && empty($element['required'])) {
                        return true;
                    }
                    throw new RuntimeException('The Community image is already attached to another layout element.');
                }
                if (($element['uid'] ?? null) === self::ELEMENT_UID) {
                    throw new RuntimeException('Conflicting layout element UID.');
                }
            }
            if (($tab['uid'] ?? null) === self::TAB_UID || ($tab['name'] ?? null) === 'Photo de la communauté') {
                throw new RuntimeException('Conflicting Community photo tab; existing tabs were not replaced.');
            }
        }

        if (!$field) {
            $field = new Assets([
                'uid' => self::FIELD_UID,
                'name' => 'Photo de la communauté',
                'handle' => self::HANDLE,
                'instructions' => 'Photo affichée à côté de « La vie à l’époque ». Choisissez une image, puis enregistrez la page Community. Sans sélection, la photo d’origine est conservée.',
                'translationMethod' => Field::TRANSLATION_METHOD_NONE,
                'allowedKinds' => ['image'],
                'restrictFiles' => true,
                'allowUploads' => true,
                'maxRelations' => 1,
                'sources' => ['volume:' . $volume->uid],
                'defaultUploadLocationSource' => 'volume:' . $volume->uid,
                'selectionLabel' => 'Choisir une photo',
                'viewMode' => 'cards',
            ]);
            if (!$fields->saveField($field)) {
                throw new RuntimeException('Unable to add Community image: ' . json_encode($field->getErrors()));
            }
        }

        $tab = new FieldLayoutTab([
            'layout' => $layout,
            'name' => 'Photo de la communauté',
            'uid' => self::TAB_UID,
            'elements' => [new CustomField($field, [
                'uid' => self::ELEMENT_UID,
                'required' => false,
            ])],
        ]);
        $tabs[] = $tab->getConfig();
        // Append to the current configuration; never import the repository's older YAML.
        $config->set($tabsPath, $tabs, 'Add optional Community history image');
        // Persist configuration inside this migration's database transaction too.
        $config->saveModifiedConfigData();
        return true;
    }

    public function safeDown(): bool
    {
        echo "The image field is retained to preserve any subsequently selected images.\n";
        return false;
    }
}
