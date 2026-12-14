<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A derived unique index shared across canonical, pending and fallback hostnames.
 * It is maintained by database triggers, including for query-builder imports.
 * It contains no configuration, credentials or independent domain lifecycle.
 */
return new class extends Migration {
    private const SOURCES = [
        'websites' => ['domain', 'canonical'],
        'pending_publisher_domains' => ['hostname', 'pending'],
        'publisher_domain_aliases' => ['hostname', 'alias'],
    ];

    public function up(): void
    {
        $driver = DB::getDriverName();
        if (!in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Shared hostname reservation requires PostgreSQL or SQLite.');
        }
        if ($driver === 'pgsql') {
            DB::statement('LOCK TABLE websites, pending_publisher_domains, publisher_domain_aliases IN SHARE ROW EXCLUSIVE MODE');
        }
        Schema::create('publisher_hostname_claims', function (Blueprint $table) {
            $table->string('hostname', 253)->primary();
            $table->string('claim_type', 16);
            $table->unsignedBigInteger('claim_id');
            $table->unique(['claim_type', 'claim_id']);
        });
        foreach (self::SOURCES as $table => [$column, $type]) {
            // A pre-existing collision deliberately fails migration, rather than silently stealing a host.
            DB::statement("INSERT INTO publisher_hostname_claims (hostname, claim_type, claim_id)
                SELECT LOWER($column), '$type', id FROM $table");
        }
        if ($driver === 'pgsql') {
            // migrate:fresh drops tables and triggers, but PostgreSQL functions can survive.
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION sync_publisher_hostname_claim() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE old_host text; new_host text;
BEGIN
    IF TG_OP <> 'INSERT' THEN
        old_host := lower(to_jsonb(OLD)->>TG_ARGV[0]);
    END IF;
    IF TG_OP <> 'DELETE' THEN
        new_host := lower(to_jsonb(NEW)->>TG_ARGV[0]);
    END IF;
    IF TG_OP = 'UPDATE' AND old_host = new_host AND OLD.id = NEW.id THEN
        RETURN NEW;
    END IF;
    IF TG_OP <> 'INSERT' THEN
        DELETE FROM publisher_hostname_claims
            WHERE hostname = old_host AND claim_type = TG_ARGV[1] AND claim_id = OLD.id;
    END IF;
    IF TG_OP <> 'DELETE' THEN
        INSERT INTO publisher_hostname_claims (hostname, claim_type, claim_id)
            VALUES (new_host, TG_ARGV[1], NEW.id);
        RETURN NEW;
    END IF;
    RETURN OLD;
END;
$$;
SQL);
            foreach (self::SOURCES as $table => [$column, $type]) {
                DB::unprepared("CREATE TRIGGER sync_hostname_claim AFTER INSERT OR UPDATE OF $column, id OR DELETE ON $table
                    FOR EACH ROW EXECUTE FUNCTION sync_publisher_hostname_claim('$column', '$type')");
            }
        } else {
            foreach (self::SOURCES as $table => [$column, $type]) {
                $name = 'sync_hostname_'.$type;
                // Explicit abort protects the invariant even under SQLite INSERT OR IGNORE.
                DB::unprepared("CREATE TRIGGER {$name}_guard_insert BEFORE INSERT ON $table
                    WHEN EXISTS (SELECT 1 FROM publisher_hostname_claims WHERE hostname=LOWER(NEW.$column)) BEGIN
                    SELECT RAISE(ABORT, 'publisher_hostname_claims conflict');
                    END");
                DB::unprepared("CREATE TRIGGER {$name}_guard_update BEFORE UPDATE OF $column, id ON $table
                    WHEN LOWER(OLD.$column) <> LOWER(NEW.$column) OR OLD.id <> NEW.id BEGIN
                    SELECT CASE WHEN EXISTS (SELECT 1 FROM publisher_hostname_claims WHERE hostname=LOWER(NEW.$column)
                        AND NOT (claim_type='$type' AND claim_id=OLD.id))
                        THEN RAISE(ABORT, 'publisher_hostname_claims conflict') END;
                    END");
                DB::unprepared("CREATE TRIGGER {$name}_insert AFTER INSERT ON $table BEGIN
                    INSERT INTO publisher_hostname_claims (hostname, claim_type, claim_id) VALUES (LOWER(NEW.$column), '$type', NEW.id);
                    END");
                DB::unprepared("CREATE TRIGGER {$name}_update AFTER UPDATE OF $column, id ON $table
                    WHEN LOWER(OLD.$column) <> LOWER(NEW.$column) OR OLD.id <> NEW.id BEGIN
                    DELETE FROM publisher_hostname_claims WHERE hostname=LOWER(OLD.$column) AND claim_type='$type' AND claim_id=OLD.id;
                    INSERT INTO publisher_hostname_claims (hostname, claim_type, claim_id) VALUES (LOWER(NEW.$column), '$type', NEW.id);
                    END");
                DB::unprepared("CREATE TRIGGER {$name}_delete AFTER DELETE ON $table BEGIN
                    DELETE FROM publisher_hostname_claims WHERE hostname=LOWER(OLD.$column) AND claim_type='$type' AND claim_id=OLD.id;
                    END");
            }
        }
    }

    public function down(): void
    {
        foreach (self::SOURCES as $table => [$column, $type]) {
            if (DB::getDriverName() === 'pgsql') {
                DB::unprepared("DROP TRIGGER IF EXISTS sync_hostname_claim ON $table");
            } else {
                foreach (['insert', 'update', 'delete', 'guard_insert', 'guard_update'] as $event) {
                    DB::unprepared("DROP TRIGGER IF EXISTS sync_hostname_{$type}_{$event}");
                }
            }
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS sync_publisher_hostname_claim()');
        }
        Schema::dropIfExists('publisher_hostname_claims');
    }
};
