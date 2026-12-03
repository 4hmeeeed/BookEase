<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The owner lays out the beach map: buildings and landmarks they can move,
 * add and remove (map_places), and each unit pinned to a building and floor.
 * A two-storey bahay kubo holds one unit per floor. Starts from the owner's
 * sketch, the nine fixed spots before this, and keeps every unit's pin.
 */
return new class extends Migration
{
    /** The fixed spots before this migration => [kind, label, centre x, centre y] on the 820 × 460 board. */
    private const SKETCH = [
        'cottage-1' => ['cottage', 'Cottage row, 1st from the sea', 109, 141],
        'cottage-2' => ['cottage', 'Cottage row, 2nd from the sea', 109, 185],
        'cottage-3' => ['cottage', 'Cottage row, 3rd from the sea', 109, 229],
        'cottage-4' => ['cottage', 'Cottage row, 4th from the sea', 109, 273],
        'kubo-1' => ['kubo', 'Bahay kubo, front left', 555, 178],
        'kubo-2' => ['kubo', 'Bahay kubo, front right', 695, 178],
        'kubo-3' => ['kubo', 'Bahay kubo, back left', 555, 338],
        'kubo-4' => ['kubo', 'Bahay kubo, back right', 695, 338],
        'function-hall' => ['hall', 'Function hall', 185, 364],
        'karaoke' => ['landmark', 'Karaoke stage', 358, 200],
    ];

    public function up(): void
    {
        Schema::create('map_places', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20); // cottage, kubo, hall, landmark
            $table->string('label', 60)->nullable();
            $table->unsignedSmallInteger('x');
            $table->unsignedSmallInteger('y');
            $table->timestamps();
        });

        Schema::table('cottages', function (Blueprint $table) {
            $table->foreignId('map_place_id')->nullable()->after('type')->constrained('map_places')->nullOnDelete();
            $table->unsignedTinyInteger('map_floor')->default(1)->after('map_place_id');
            $table->unique(['map_place_id', 'map_floor']);
        });

        $now = now();
        foreach (self::SKETCH as $spot => [$kind, $label, $x, $y]) {
            $placeId = DB::table('map_places')->insertGetId([
                'kind' => $kind, 'label' => $label, 'x' => $x, 'y' => $y, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('cottages')->where('map_spot', $spot)->update(['map_place_id' => $placeId, 'map_floor' => 1]);
        }

        Schema::table('cottages', function (Blueprint $table) {
            $table->dropUnique(['map_spot']);
            $table->dropColumn('map_spot');
        });
    }

    public function down(): void
    {
        Schema::table('cottages', function (Blueprint $table) {
            $table->string('map_spot', 30)->nullable()->unique()->after('type');
        });

        $spots = array_flip(array_map(fn (array $row) => $row[1], self::SKETCH));
        foreach (DB::table('map_places')->whereIn('label', array_keys($spots))->get() as $place) {
            DB::table('cottages')->where('map_place_id', $place->id)->where('map_floor', 1)->update(['map_spot' => $spots[$place->label]]);
        }

        Schema::table('cottages', function (Blueprint $table) {
            // The foreign key leans on the unique index: drop it first.
            $table->dropForeign(['map_place_id']);
            $table->dropUnique(['map_place_id', 'map_floor']);
            $table->dropColumn(['map_place_id', 'map_floor']);
        });
        Schema::dropIfExists('map_places');
    }
};
