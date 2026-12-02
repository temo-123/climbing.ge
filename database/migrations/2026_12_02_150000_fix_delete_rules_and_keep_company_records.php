<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Delete rules of the foreign keys, so deleting one thing removes exactly the rows
 * that cannot live without it and nothing else (docs/BACKEND/DATA_DELETION.md):
 *
 *  CASCADE  — child rows that belong to the parent (options of a product, sectors of
 *             a crag, comments of an article, pivots ...). Many of these were NO ACTION,
 *             so the delete failed with a 500 half-way.
 *  SET NULL — rows that only point at the parent and must survive it: products of a
 *             brand / subcategory (were CASCADE: deleting a brand deleted its products),
 *             tours of a category (were CASCADE, with their reservations), order lines of
 *             a product / option (the code used to delete them), reservations of a tour,
 *             blog posts and training payments of a deleted user.
 *  RESTRICT — an address used by an order can no longer be deleted (it was cascaded
 *             away, leaving the order without a delivery address).
 *
 * Order lines (title, option, currency, sale type) and reservations (tour title) get a
 * snapshot, filled
 * here for every existing row, so an order still says what was bought after the
 * product is gone.
 *
 * Safe on a database full of data:
 *  - no row is ever deleted; columns are only made NULLABLE, never narrowed;
 *  - the existing key is found by its column (not its name — names differ between
 *    databases) and dropped before the new one is added;
 *  - an orphan link (parent row already missing) on a nullable column is set to NULL;
 *    if a CASCADE / RESTRICT key still meets orphans, that one key is skipped and a
 *    warning printed — nothing is deleted to make room for it;
 *  - every step checks the current state first, so the migration can be re-run after
 *    an interruption (MySQL DDL is not transactional).
 */
return new class extends Migration
{
    // [child table, column, parent table, new rule, old rule, make nullable]
    private function rules(): array
    {
        return [
            // ── guide: rows that belong to their parent ──
            ['article_comments', 'article_id', 'articles', 'CASCADE', 'NO ACTION', false],
            ['article_images', 'article_id', 'articles', 'CASCADE', 'NO ACTION', false],
            ['article_other_urls', 'article_id', 'articles', 'CASCADE', 'NO ACTION', false],
            ['general_info_article', 'article_id', 'articles', 'CASCADE', 'NO ACTION', false],
            ['general_info_article', 'info_id', 'general_infos', 'CASCADE', 'NO ACTION', false],
            ['general_info_event', 'event_id', 'events', 'CASCADE', 'NO ACTION', false],
            ['general_info_event', 'info_id', 'general_infos', 'CASCADE', 'NO ACTION', false],
            ['live_cameras', 'article_id', 'articles', 'CASCADE', 'NO ACTION', false],
            ['sectors', 'article_id', 'articles', 'CASCADE', 'NO ACTION', false],
            ['spot_rocks_images', 'article_id', 'articles', 'CASCADE', 'NO ACTION', false],
            ['sector_images', 'sector_id', 'sectors', 'CASCADE', 'NO ACTION', false],
            ['sector_local_image_sector', 'image_id', 'sector_local_images', 'CASCADE', 'NO ACTION', false],
            ['sector_local_image_sector', 'sector_id', 'sectors', 'CASCADE', 'NO ACTION', false],
            ['sector_local_images_json_sectors', 'sect_loc_img_json_id', 'sector_local_images_jsons', 'CASCADE', 'NO ACTION', false],
            ['sport_route_reviews', 'route_id', 'routes', 'CASCADE', 'NO ACTION', false],
            ['suport_local_bisnes_images', 'bisnes_id', 'suport_local_bisneses', 'CASCADE', 'NO ACTION', false],

            // ── shop: rows that belong to their parent ──
            ['product_subcategories', 'category_id', 'product_categories', 'CASCADE', 'NO ACTION', false],
            ['product_options', 'product_id', 'products', 'CASCADE', 'NO ACTION', false],
            ['product_feedbacks', 'product_id', 'products', 'CASCADE', 'NO ACTION', false],
            ['user_product_feedbacks', 'feedback_id', 'product_feedbacks', 'CASCADE', 'NO ACTION', false],
            ['user_product_feedbacks', 'user_id', 'users', 'CASCADE', 'NO ACTION', false],
            ['favorite_products', 'product_id', 'products', 'CASCADE', 'NO ACTION', false],
            ['favorite_products', 'user_id', 'users', 'CASCADE', 'NO ACTION', false],
            ['carts', 'option_id', 'product_options', 'CASCADE', 'NO ACTION', false],
            ['carts', 'user_id', 'users', 'CASCADE', 'NO ACTION', false],
            ['warehouses_product_options', 'product_option_id', 'product_options', 'CASCADE', 'NO ACTION', false],
            // the controller refuses to delete a warehouse that still holds stock
            ['warehouses_product_options', 'warehouse_id', 'warehouses', 'CASCADE', 'NO ACTION', false],
            ['article_comment_user', 'user_id', 'users', 'CASCADE', 'NO ACTION', false],

            // ── rows that must survive their parent ──
            ['products', 'brand_id', 'product_brands', 'SET NULL', 'CASCADE', false],
            ['products', 'subcategory_id', 'product_subcategories', 'SET NULL', 'CASCADE', false],
            ['order_products', 'product_id', 'products', 'SET NULL', 'NO ACTION', false],
            ['order_products', 'product_option_id', 'product_options', 'SET NULL', 'NO ACTION', false],
            ['tours', 'category_id', 'tour_categories', 'SET NULL', 'CASCADE', true],
            ['tour_reservations', 'tour_id', 'tours', 'SET NULL', 'CASCADE', true],
            ['posts', 'user_id', 'users', 'SET NULL', 'NO ACTION', true],
            ['user_training_payments', 'user_id', 'users', 'SET NULL', 'CASCADE', true],

            // ── an address on an order cannot be deleted ──
            ['user_adrese_order', 'user_adrese_id', 'user_adreses', 'RESTRICT', 'CASCADE', false],
            ['custom_order_addresses_order', 'custom_order_address_id', 'custom_order_addresses', 'RESTRICT', 'CASCADE', false],
        ];
    }

    public function up(): void
    {
        $this->add_snapshot_columns();
        $this->backfill_snapshots();

        foreach ($this->rules() as [$table, $column, $parent, $rule, , $nullable]) {
            $this->apply($table, $column, $parent, $rule, $nullable);
        }
    }

    public function down(): void
    {
        // Old delete rules come back; columns stay nullable (rows may hold NULL by now)
        foreach ($this->rules() as [$table, $column, $parent, , $old]) {
            $this->apply($table, $column, $parent, $old, false);
        }

        Schema::table('order_products', function (Blueprint $table) {
            foreach (['product_title', 'product_title_ka', 'option_name', 'currency', 'sale_type'] as $c) {
                if (Schema::hasColumn('order_products', $c)) $table->dropColumn($c);
            }
        });
        Schema::table('tour_reservations', function (Blueprint $table) {
            foreach (['tour_title', 'tour_title_ka'] as $c) {
                if (Schema::hasColumn('tour_reservations', $c)) $table->dropColumn($c);
            }
        });
    }

    // ── snapshots ───────────────────────────────────────────────────────────

    private function add_snapshot_columns(): void
    {
        Schema::table('order_products', function (Blueprint $table) {
            if (!Schema::hasColumn('order_products', 'product_title')) $table->string('product_title')->nullable();
            if (!Schema::hasColumn('order_products', 'product_title_ka')) $table->string('product_title_ka')->nullable();
            if (!Schema::hasColumn('order_products', 'option_name')) $table->string('option_name')->nullable();
            if (!Schema::hasColumn('order_products', 'currency')) $table->string('currency', 10)->nullable();
            if (!Schema::hasColumn('order_products', 'sale_type')) $table->string('sale_type', 50)->nullable();
        });
        Schema::table('tour_reservations', function (Blueprint $table) {
            if (!Schema::hasColumn('tour_reservations', 'tour_title')) $table->string('tour_title')->nullable();
            if (!Schema::hasColumn('tour_reservations', 'tour_title_ka')) $table->string('tour_title_ka')->nullable();
        });
    }

    // Fills only empty snapshot cells, from the rows that exist today
    private function backfill_snapshots(): void
    {
        DB::statement("
            UPDATE order_products op
            LEFT JOIN product_options o ON o.id = op.product_option_id
            LEFT JOIN product_option_combinations c ON c.id = op.combination_id
            LEFT JOIN products p ON p.id = COALESCE(op.product_id, o.product_id, c.product_id)
            LEFT JOIN locale_products us ON us.id = p.us_product_id
            LEFT JOIN locale_products ka ON ka.id = p.ka_product_id
            SET op.product_title    = COALESCE(op.product_title, NULLIF(us.title, ''), NULLIF(ka.title, ''), p.url_title),
                op.product_title_ka = COALESCE(op.product_title_ka, NULLIF(ka.title, ''), NULLIF(us.title, '')),
                op.option_name      = COALESCE(op.option_name, o.name, c.name),
                op.currency         = COALESCE(op.currency, o.currency),
                op.sale_type        = COALESCE(op.sale_type, p.sale_type)
        ");

        DB::statement("
            UPDATE tour_reservations r
            LEFT JOIN tours t ON t.id = r.tour_id
            LEFT JOIN locale_tours us ON us.id = t.us_tour_id
            LEFT JOIN locale_tours ka ON ka.id = t.ka_tour_id
            SET r.tour_title    = COALESCE(r.tour_title, NULLIF(us.title, ''), NULLIF(ka.title, ''), t.url_title),
                r.tour_title_ka = COALESCE(r.tour_title_ka, NULLIF(ka.title, ''), NULLIF(us.title, ''))
        ");
    }

    // ── foreign keys ────────────────────────────────────────────────────────

    private function apply(string $table, string $column, string $parent, string $rule, bool $make_nullable): void
    {
        if (!Schema::hasTable($table) || !Schema::hasTable($parent) || !Schema::hasColumn($table, $column)) {
            $this->warn("$table.$column: table or column missing — skipped");
            return;
        }

        $existing = DB::selectOne("
            SELECT k.CONSTRAINT_NAME name, r.DELETE_RULE delete_rule, r.UPDATE_RULE update_rule
            FROM information_schema.KEY_COLUMN_USAGE k
            JOIN information_schema.REFERENTIAL_CONSTRAINTS r
              ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = ? AND k.COLUMN_NAME = ?
              AND k.REFERENCED_TABLE_NAME = ?
            LIMIT 1", [$table, $column, $parent]);

        $col = DB::selectOne("
            SELECT COLUMN_TYPE type, IS_NULLABLE nullable
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?", [$table, $column]);
        $is_nullable = $col->nullable === 'YES';
        $needs_nullable = $make_nullable && !$is_nullable;

        // already right — nothing to do
        if ($existing && $existing->delete_rule === $rule && !$needs_nullable) {
            return;
        }

        if ($existing) {
            DB::statement("ALTER TABLE `$table` DROP FOREIGN KEY `{$existing->name}`");
        }

        if ($needs_nullable) {
            DB::statement("ALTER TABLE `$table` MODIFY `$column` {$col->type} NULL");
            $is_nullable = true;
        }

        // parent rows that no longer exist
        $orphans = DB::table("$table as c")
            ->leftJoin("$parent as p", 'p.id', '=', "c.$column")
            ->whereNotNull("c.$column")->whereNull('p.id')->count();
        if ($orphans > 0) {
            if ($is_nullable) {
                DB::table($table)->whereNotNull($column)
                    ->whereNotIn($column, DB::table($parent)->select('id'))
                    ->update([$column => null]);
                $this->warn("$table.$column: $orphans link(s) to missing $parent rows set to NULL");
            } else {
                $this->warn("$table.$column: $orphans row(s) point at missing $parent rows — key NOT added, rows left untouched");
                return;
            }
        }

        $name = $existing->name ?? substr("{$table}_{$column}_foreign", 0, 64);
        $on_update = $existing->update_rule ?? 'NO ACTION';
        DB::statement("ALTER TABLE `$table` ADD CONSTRAINT `$name` FOREIGN KEY (`$column`) REFERENCES `$parent` (`id`) ON DELETE $rule ON UPDATE $on_update");
    }

    private function warn(string $message): void
    {
        if (app()->runningInConsole()) {
            fwrite(STDERR, "  ! $message\n");
        }
        \Illuminate\Support\Facades\Log::warning("[delete rules migration] $message");
    }
};
