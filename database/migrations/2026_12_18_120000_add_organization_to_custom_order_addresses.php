<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff orders placed for an organization — any company (e.g. an LLC), entered
 * in the custom-order modal: name, identification code, legal address, bank
 * account. The name/surname on the row is its contact person.
 * partner_organization_id is set only when the company is also a partner
 * organization (its discount applies); it's only a link, so a deleted partner
 * leaves the order with the company's own data (NULL link).
 * See docs/FUNCTIONS_DOCS/shop/custom_order_modal.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_order_addresses', function (Blueprint $table) {
            if (!Schema::hasColumn('custom_order_addresses', 'organization_name')) {
                $table->string('organization_name', 191)->nullable()->after('surname');
            }
            if (!Schema::hasColumn('custom_order_addresses', 'organization_code')) {
                $table->string('organization_code', 50)->nullable()->after('organization_name');
            }
            if (!Schema::hasColumn('custom_order_addresses', 'organization_address')) {
                $table->string('organization_address', 255)->nullable()->after('organization_code');
            }
            if (!Schema::hasColumn('custom_order_addresses', 'organization_bank_account')) {
                $table->string('organization_bank_account', 64)->nullable()->after('organization_address');
            }
            if (!Schema::hasColumn('custom_order_addresses', 'partner_organization_id')) {
                $table->unsignedBigInteger('partner_organization_id')->nullable()->after('organization_bank_account');
                $table->foreign('partner_organization_id')->references('id')->on('partner_organizations')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('custom_order_addresses', function (Blueprint $table) {
            if (Schema::hasColumn('custom_order_addresses', 'partner_organization_id')) {
                $table->dropForeign(['partner_organization_id']);
                $table->dropColumn('partner_organization_id');
            }
            foreach (['organization_bank_account', 'organization_address', 'organization_code', 'organization_name'] as $col) {
                if (Schema::hasColumn('custom_order_addresses', $col)) $table->dropColumn($col);
            }
        });
    }
};
