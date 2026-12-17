<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 5 fulfilment, stage 1 (docs/prototype/fulfillment_shipment_spec.md
     * §2-§3): the two new RequestStatus cases and the shipment columns for
     * both legs. All nullable -- nothing writes them until the stage 2-5
     * actions exist.
     *
     * part_requests.status is a native MySQL ENUM, so the new
     * in_transit_to_us / at_warehouse cases need the column's allowed values
     * widened too, or MySQL rejects them with "Data truncated for column
     * 'status'" (CONVENTIONS.md's native-enum note). sqlite has no enum
     * constraint, so the ALTER is MySQL-only.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE part_requests MODIFY status ENUM('new', 'vendor_inquiry', 'quoted', 'awaiting_payment', 'paid', 'ordered_to_vendor', 'in_transit_to_us', 'at_warehouse', 'shipped', 'received', 'procurement_failed') NOT NULL DEFAULT 'new'");
        }

        Schema::table('part_requests', function (Blueprint $table) {
            // Leg 1 -- vendor -> Heiwa.
            $table->timestamp('vendor_shipped_at')->nullable()->after('receiving_address_line2');
            $table->string('vendor_carrier')->nullable()->after('vendor_shipped_at');
            // Null when the vendor hands the part over in person (carry).
            $table->string('vendor_tracking')->nullable()->after('vendor_carrier');
            // Uploaded vendor invoice, on the private default disk.
            $table->string('vendor_invoice_path')->nullable()->after('vendor_tracking');
            $table->timestamp('received_at_warehouse_at')->nullable()->after('vendor_invoice_path');

            // Leg 2 -- Heiwa -> buyer.
            $table->timestamp('shipped_to_buyer_at')->nullable()->after('received_at_warehouse_at');
            $table->string('buyer_carrier')->nullable()->after('shipped_to_buyer_at');
            $table->string('buyer_tracking')->nullable()->after('buyer_carrier');
            $table->timestamp('delivered_at')->nullable()->after('buyer_tracking');
        });
    }

    public function down(): void
    {
        Schema::table('part_requests', function (Blueprint $table) {
            $table->dropColumn([
                'vendor_shipped_at', 'vendor_carrier', 'vendor_tracking', 'vendor_invoice_path', 'received_at_warehouse_at',
                'shipped_to_buyer_at', 'buyer_carrier', 'buyer_tracking', 'delivered_at',
            ]);
        });

        // Fold the new statuses back before narrowing, or the narrowing ALTER
        // rejects those rows: both sit between the vendor order and shipping.
        DB::table('part_requests')->whereIn('status', ['in_transit_to_us', 'at_warehouse'])->update(['status' => 'ordered_to_vendor']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE part_requests MODIFY status ENUM('new', 'vendor_inquiry', 'quoted', 'awaiting_payment', 'paid', 'ordered_to_vendor', 'procurement_failed', 'shipped', 'received') NOT NULL DEFAULT 'new'");
        }
    }
};
