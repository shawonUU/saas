<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('authority_modules', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('name_bn')->nullable(); $table->string('slug')->unique();
            $table->string('icon',80)->nullable(); $table->unsignedInteger('sort_order')->default(0); $table->erpCommonColumns();
        });
        Schema::create('authority_menus', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('module_id'); $table->string('name'); $table->string('name_bn')->nullable();
            $table->string('slug'); $table->string('route_name')->nullable(); $table->string('icon',80)->nullable();
            $table->unsignedInteger('sort_order')->default(0); $table->unique(['module_id','slug'],'authority_menus_parent_slug'); $table->erpCommonColumns();
        });
        Schema::create('authority_child_menus', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('menu_id'); $table->string('name'); $table->string('name_bn')->nullable();
            $table->string('slug'); $table->string('route_name')->nullable(); $table->string('icon',80)->nullable();
            $table->unsignedInteger('sort_order')->default(0); $table->unique(['menu_id','slug'],'authority_children_parent_slug'); $table->erpCommonColumns();
        });
        Schema::create('authority_roles', function (Blueprint $table) {
            $table->id(); $table->string('name')->unique(); $table->boolean('is_system')->default(false); $table->erpCommonColumns();
        });
        Schema::create('authority_role_accesses', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('role_id'); $table->string('scope_type',12); $table->unsignedBigInteger('scope_id');
            foreach (['view','create','update','delete'] as $action) $table->boolean('can_'.$action)->default(false);
            $table->unique(['role_id','scope_type','scope_id'],'authority_role_scope_unique'); $table->erpCommonColumns();
        });
        Schema::create('authority_user_accesses', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('authority_user_id'); $table->string('scope_type',12); $table->unsignedBigInteger('scope_id');
            foreach (['view','create','update','delete'] as $action) $table->tinyInteger('can_'.$action)->nullable();
            $table->unique(['authority_user_id','scope_type','scope_id'],'authority_user_scope_unique'); $table->erpCommonColumns();
        });
        Schema::create('authority_permissions', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('name_bn')->nullable(); $table->string('key')->unique();
            $table->text('description')->nullable(); $table->erpCommonColumns();
        });
        Schema::create('authority_role_permissions', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('role_id'); $table->unsignedBigInteger('permission_id');
            $table->unique(['role_id','permission_id'],'authority_role_extra_unique'); $table->erpCommonColumns();
        });
        Schema::create('authority_user_permissions', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('authority_user_id'); $table->unsignedBigInteger('permission_id');
            $table->boolean('allowed')->default(false); $table->unique(['authority_user_id','permission_id'],'authority_user_extra_unique'); $table->erpCommonColumns();
        });
        Schema::table('authority_users', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id')->nullable(); $table->boolean('is_super_admin')->default(false);
        });
    }
    public function down(): void
    {
        Schema::table('authority_users', function (Blueprint $table) { $table->dropColumn(['role_id','is_super_admin']); });
        foreach (['authority_user_permissions','authority_role_permissions','authority_permissions','authority_user_accesses',
            'authority_role_accesses','authority_roles','authority_child_menus','authority_menus','authority_modules'] as $table) Schema::dropIfExists($table);
    }
};
