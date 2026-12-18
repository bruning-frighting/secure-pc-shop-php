<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lược đồ ứng dụng cho môi trường Laravel (SQLite kiểm thử và dự phòng). Cột và ràng buộc khớp
 * database/01_schema.sql (SQL Server là nguồn chuẩn khi triển khai; trigger/view nằm trong file SQL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('email', 255)->unique();
            $t->boolean('email_verified')->default(false);
            $t->string('password_hash', 255);
            $t->string('full_name', 120);
            $t->text('phone_enc')->nullable();
            $t->string('phone_hash', 64)->nullable()->unique();
            $t->boolean('phone_verified')->default(false);
            $t->text('address_enc')->nullable();
            $t->string('role', 20)->default('customer');
            $t->boolean('is_active')->default(true);
            $t->integer('failed_logins')->default(0);
            $t->dateTime('locked_until')->nullable();
            $t->text('totp_secret_enc')->nullable();
            $t->boolean('totp_enabled')->default(false);
            $t->bigInteger('totp_last_counter')->nullable();
            $t->boolean('mfa_email')->default(false);
            $t->boolean('mfa_sms')->default(false);
            $t->integer('session_version')->default(1);
            $t->dateTime('created_at')->useCurrent();
            $t->dateTime('last_login_at')->nullable();
            $t->dateTime('password_changed_at')->nullable();
        });

        Schema::create('webauthn_credentials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users');
            $t->string('credential_id', 255)->unique();
            $t->text('public_key');
            $t->unsignedBigInteger('sign_count')->default(0);
            $t->string('name', 60);
            $t->boolean('is_active')->default(true);
            $t->dateTime('created_at')->useCurrent();
            $t->dateTime('last_used_at')->nullable();
        });

        Schema::create('otp_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->string('purpose', 30);
            $t->string('channel', 10);
            $t->string('target_hash', 64);
            $t->string('ref', 64)->nullable();
            $t->string('code_hash', 64);
            $t->integer('attempts')->default(0);
            $t->dateTime('expires_at');
            $t->dateTime('consumed_at')->nullable();
            $t->dateTime('created_at')->useCurrent();
            $t->index(['purpose', 'target_hash', 'created_at'], 'idx_otp_lookup');
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('slug', 100)->unique();
            $t->string('icon', 50)->default('laptop');
            $t->integer('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->constrained('categories');
            $t->string('sku', 50)->unique();
            $t->string('name', 200);
            $t->string('slug', 220)->unique();
            $t->string('brand', 60);
            $t->string('short_desc', 300)->default('');
            $t->text('description')->default('');
            $t->text('specs')->default('');
            $t->string('highlights', 300)->default('');
            $t->unsignedBigInteger('price');
            $t->unsignedBigInteger('old_price')->nullable();
            $t->integer('stock')->default(0);
            $t->integer('warranty_months')->default(12);
            $t->string('image', 100)->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_featured')->default(false);
            $t->dateTime('created_at')->useCurrent();
            $t->index(['category_id', 'is_active'], 'idx_products_cat');
        });

        Schema::create('product_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained('products');
            $t->string('filename', 100);
            $t->string('alt', 200)->default('');
            $t->string('credit', 400)->default('');
            $t->integer('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->index(['product_id', 'sort_order'], 'idx_images_product');
        });

        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained('products');
            $t->foreignId('user_id')->constrained('users');
            $t->smallInteger('rating');
            $t->text('content');
            $t->dateTime('created_at')->useCurrent();
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('order_code', 20)->unique();
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->string('status', 20)->default('pending');
            $t->string('payment_method', 20);
            $t->string('payment_status', 20)->default('unpaid');
            $t->unsignedBigInteger('subtotal');
            $t->unsignedBigInteger('shipping_fee')->default(0);
            $t->unsignedBigInteger('total');
            $t->string('recipient_name', 120);
            $t->text('phone_enc');
            $t->text('email_enc')->nullable();
            $t->string('province_code', 5);
            $t->string('ward_code', 10);
            $t->text('address_enc');
            $t->string('note', 500)->default('');
            $t->dateTime('created_at')->useCurrent();
            $t->dateTime('paid_at')->nullable();
            $t->index(['user_id', 'created_at'], 'idx_orders_user');
        });

        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('orders');
            $t->foreignId('product_id')->constrained('products');
            $t->string('product_name', 200);
            $t->unsignedBigInteger('unit_price');
            $t->integer('quantity');
        });

        Schema::create('payment_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('orders');
            $t->string('provider', 20);
            $t->string('txn_ref', 64);
            $t->unsignedBigInteger('amount');
            $t->string('status', 20)->default('created');
            $t->string('gateway_txn_no', 64)->nullable();
            $t->string('response_code', 10)->nullable();
            $t->dateTime('created_at')->useCurrent();
            $t->dateTime('updated_at')->nullable();
            $t->unique(['provider', 'txn_ref'], 'uq_provider_txn');
            $t->index(['order_id', 'status'], 'idx_txn_order');
        });

        Schema::create('security_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('event', 50);
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->string('detail', 500)->nullable();
            $t->dateTime('created_at')->useCurrent();
            $t->index(['event', 'created_at'], 'idx_sec_events');
        });

        Schema::create('db_audit_log', function (Blueprint $t) {
            $t->id();
            $t->string('table_name', 64);
            $t->integer('record_id')->nullable();
            $t->string('action', 10);
            $t->text('old_data')->nullable();
            $t->text('new_data')->nullable();
            $t->string('db_user', 128);
            $t->string('app_name', 128)->nullable();
            $t->string('host_name', 128)->nullable();
            $t->dateTime('changed_at')->useCurrent();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('db_audit_log');
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('otp_codes');
        Schema::dropIfExists('webauthn_credentials');
        Schema::dropIfExists('users');
    }
};
