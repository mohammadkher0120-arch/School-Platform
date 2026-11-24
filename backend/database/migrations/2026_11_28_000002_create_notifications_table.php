<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE public.notifications (
                id uuid PRIMARY KEY,
                -- A monotonic key for cursor pagination. The uuid has no order.
                seq bigint GENERATED ALWAYS AS IDENTITY,
                type varchar(255) NOT NULL,
                notifiable_type varchar(255) NOT NULL,
                notifiable_id bigint NOT NULL,
                data jsonb NOT NULL,
                read_at timestamptz,
                created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uq_notifications_seq UNIQUE (seq),
                CONSTRAINT chk_notifications_data_object CHECK (jsonb_typeof(data) = 'object')
            );
            CREATE INDEX idx_notifications_recipient ON public.notifications (notifiable_type, notifiable_id, seq DESC);
            -- One notification per recipient and event. Retried or repeated jobs cannot notify twice.
            CREATE UNIQUE INDEX uq_notifications_dedupe ON public.notifications (notifiable_type, notifiable_id, (data ->> 'dedupe_key'))
                WHERE data ? 'dedupe_key';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE public.notifications');
    }
};
