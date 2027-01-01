<?php

namespace App\Models\Concerns;

use App\Services\Html\RichTextSanitizer;

/**
 * Cleans the model's rich-text columns (const HTML_FIELDS) on every save. Query-builder
 * writes (insertGetId, ::where()->update()) fire no model events: pass them through
 * clean_html_fields() first.
 */
trait SanitizesHtml
{
    public static function bootSanitizesHtml(): void
    {
        static::saving(function ($model) {
            // only what was changed: opening and saving a form leaves older texts as they are
            foreach (static::HTML_FIELDS as $field) {
                if ($model->isDirty($field) && is_string($model->$field)) $model->$field = RichTextSanitizer::clean($model->$field);
            }
        });
    }

    public static function clean_html_fields(array $data): array
    {
        foreach (static::HTML_FIELDS as $field) {
            if (isset($data[$field]) && is_string($data[$field])) $data[$field] = RichTextSanitizer::clean($data[$field]);
        }
        return $data;
    }
}
