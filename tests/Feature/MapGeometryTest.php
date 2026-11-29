<?php

namespace Tests\Feature;

use App\Models\Guide\MapFeature;
use App\Models\Guide\Region;
use App\Models\User;
use App\Services\MapGeometryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Own map geometry: KML parsing, idempotent import keeping manual features,
 * admin editor API, public map endpoints. docs/FUNCTIONS_DOCS/guide/map_geometry.md
 */
class MapGeometryTest extends TestCase
{
    use DatabaseTransactions;

    private const H = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private const KML = <<<'KML'
<?xml version="1.0" encoding="UTF-8"?>
<kml xmlns="http://www.opengis.net/kml/2.2"><Document><name>Test</name><Folder><name>L</name>
  <Placemark><name>Climbing in Sveri</name><description>https://climbing.ge/outdoor/Climbing_In_Sveri(Chiatura)</description>
    <styleUrl>#icon-1771-FFEA00</styleUrl><Point><coordinates>43.3009036,42.2379427,0</coordinates></Point></Placemark>
  <Placemark><name>Parking 1</name><description><![CDATA[Free<br>parking]]></description><styleUrl>#icon-1644-0288D1</styleUrl>
    <Point><coordinates>43.30,42.24,0</coordinates></Point></Placemark>
  <Placemark><name>From parking to camp</name><styleUrl>#line-000000-1200</styleUrl>
    <LineString><coordinates>43.30,42.24,0 43.31,42.25,0</coordinates></LineString></Placemark>
  <Placemark><name>Zone</name><MultiGeometry><Polygon><outerBoundaryIs><LinearRing><coordinates>
    43.1,42.1,0 43.2,42.1,0 43.2,42.2,0 43.1,42.1,0</coordinates></LinearRing></outerBoundaryIs></Polygon></MultiGeometry></Placemark>
</Folder></Document></kml>
KML;

    private function region(): Region
    {
        $r = new Region();
        $r->us_name = 'Test region'; $r->ka_name = 'ტესტი'; $r->us_text = ''; $r->ka_text = '';
        $r->map = '<iframe src="https://www.google.com/maps/d/u/0/embed?mid=TESTMID1234567890abc&amp;ehbc=2E312F"></iframe>';
        Queue::fake();
        $r->save();
        return $r;
    }

    private function admin(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Map', 'surname' => 'Admin', 'email' => 'map-' . Str::random(10) . '@example.test',
            'password' => bcrypt('secret'), 'email_verified_at' => now(), 'birthday' => '1990-01-01',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_role')->insert(['user_id' => $id, 'role_id' => DB::table('roles')->where('slug', 'admin')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        $u = User::find($id);
        Sanctum::actingAs($u);
        return $u;
    }

    public function test_kml_parsing(): void
    {
        $f = MapGeometryService::parse_kml(self::KML);

        $this->assertCount(4, $f);
        $this->assertSame(['point', 'point', 'line', 'area'], array_column($f, 'kind'));
        $this->assertSame([[42.2379427, 43.3009036]], $f[0]['coords']);          // lng,lat → [lat, lng]
        $this->assertSame('crag', $f[0]['type']);
        $this->assertSame('#FFEA00', $f[0]['color']);
        $this->assertSame('parking', $f[1]['type']);
        $this->assertSame("Free\nparking", $f[1]['note']);
        $this->assertSame('approach', $f[2]['type']);                              // a line is never a "camp"
        $this->assertSame('#000000', $f[2]['color']);
        $this->assertCount(3, $f[3]['coords']);                                    // ring not closed
        $this->assertNull($f[0]['note']);                                          // the climbing.ge URL is removed
    }

    public function test_import_is_idempotent_and_keeps_manual_features(): void
    {
        Http::fake(['www.google.com/maps/d/kml*' => Http::response(self::KML, 200, ['Content-Type' => 'application/vnd.google-earth.kml+xml'])]);
        $region = $this->region();
        $manual = $region->map_features()->create(['kind' => 'point', 'type' => 'hut', 'title' => 'Hand made', 'coords' => [[42.5, 43.5]], 'source' => 'manual']);

        $r = MapGeometryService::import_record($region);
        $this->assertNull($r['error']);
        $this->assertSame(4, $region->map_features()->where('source', 'google_kml')->count());
        $this->assertNotNull($region->fresh()->latitude);                         // bbox centre for a region

        MapGeometryService::import_record($region->fresh());
        $this->assertSame(4, $region->map_features()->where('source', 'google_kml')->count());
        $this->assertTrue(MapFeature::whereKey($manual->id)->exists());
    }

    public function test_private_my_map_is_reported_not_thrown(): void
    {
        Http::fake(['www.google.com/maps/d/kml*' => Http::response('<html>Sign in</html>', 200)]);
        $r = MapGeometryService::import_record($this->region());
        $this->assertStringContainsString('not public', $r['error']);
    }

    public function test_admin_save_and_public_json(): void
    {
        $region = $this->region();
        $this->admin();

        $this->postJson("/api/set_map/features/region/{$region->id}", [
            'latitude' => 42.3, 'longitude' => 43.3,
            'features' => [['kind' => 'line', 'coords' => [[42.3, 43.3]]]],
        ], self::H)->assertStatus(422);                                            // a line needs 2 points

        $res = $this->postJson("/api/set_map/features/region/{$region->id}", [
            'latitude' => 43.3, 'longitude' => 42.3,
            'features' => [['kind' => 'point', 'type' => 'parking', 'title' => 'P', 'ka_title' => 'პ', 'coords' => [[42.3, 43.3]], 'color' => '#0288d1']],
        ], self::H)->assertOk();
        $this->assertSame('manual', $res->json('features.0.source'));
        $this->assertSame('#0288D1', $res->json('features.0.color'));

        $json = $this->getJson('/api/get_region/get_local_regions/ka', self::H)->assertOk()->json();
        $mine = collect($json)->firstWhere('id', $region->id);
        $this->assertSame(43.3, $mine['latitude']);                               // a JSON number
        $this->assertSame('პ', $mine['map_features'][0]['title']);
        $this->assertSame([[42.3, 43.3]], $mine['map_features'][0]['coords']);

        $this->getJson('/api/map/regions/en', self::H)->assertOk()->assertJsonStructure(['regions' => [['id', 'name', 'map', 'latitude', 'longitude', 'map_features']], 'articles']);
        $this->getJson('/api/map/category/nope/en', self::H)->assertNotFound();
    }

    public function test_site_map_endpoint(): void
    {
        $json = $this->getJson('/api/map/site/en', self::H)->assertOk()
            ->assertHeader('Cache-Control', 'max-age=3600, public')
            ->assertJsonStructure(['map', 'latitude', 'longitude', 'map_features', 'articles', 'summits'])
            ->json();
        foreach ($json['articles'] as $a) {
            $this->assertIsFloat($a['latitude']);
            $this->assertContains($a['category'], ['outdoor', 'ice', 'indoor']);       // spots only, no mount routes
        }
        foreach ($json['summits'] as $s) {
            $this->assertIsFloat($s['latitude']);
            $this->assertArrayHasKey('url_title', $s);
        }
    }

    public function test_editor_needs_permission(): void
    {
        $region = $this->region();
        $id = DB::table('users')->insertGetId([
            'name' => 'No', 'surname' => 'Perm', 'email' => 'map-' . Str::random(10) . '@example.test',
            'password' => bcrypt('secret'), 'email_verified_at' => now(), 'birthday' => '1990-01-01',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs(User::find($id));
        $this->getJson("/api/set_map/features/region/{$region->id}", self::H)->assertStatus(403);
    }

    public function test_saving_map_queues_import(): void
    {
        Queue::fake();
        $region = $this->region();
        $region->map = '<iframe src="https://www.google.com/maps/d/embed?mid=OTHERMID1234567890abc"></iframe>';
        $region->save();
        Queue::assertPushed(\App\Jobs\ImportGoogleMapJob::class);
    }

    public function test_types_from_name_and_folder(): void
    {
        $kml = <<<'KML'
<?xml version="1.0" encoding="UTF-8"?>
<kml xmlns="http://www.opengis.net/kml/2.2"><Document>
  <Folder><name>Camping</name>
    <Placemark><name>Betlemi hut (meteo)</name><Point><coordinates>44.5,42.6,0</coordinates></Point></Placemark>
    <Placemark><name>Katskhi haus</name><Point><coordinates>43.2,42.2,0</coordinates></Point></Placemark></Folder>
  <Folder><name>Mountains</name>
    <Placemark><name>Caukhi masiv</name><Point><coordinates>44.7,42.5,0</coordinates></Point></Placemark></Folder>
  <Folder><name>Shop</name>
    <Placemark><name>X TREME</name><Point><coordinates>44.7,41.7,0</coordinates></Point></Placemark></Folder>
  <Folder><name>outdoor climbing zone</name>
    <Placemark><name>Rock climbing at Caukhi camp</name><Point><coordinates>44.7,42.5,0</coordinates></Point></Placemark></Folder>
</Document></kml>
KML;
        $f = MapGeometryService::parse_kml($kml);
        $this->assertSame(['hut', 'camp', 'summit', 'shop', 'crag'], array_column($f, 'type'));

        $this->assertSame('sector', MapGeometryService::guess_type('Sector "Fuel station"', 'point'));
        $this->assertSame('hut', MapGeometryService::guess_type('Altihut 3014', 'point'));
        $this->assertSame('food', MapGeometryService::guess_type('Bar Nowland', 'point'));
        $this->assertSame('bus_stop', MapGeometryService::guess_type('Cableways Central Station', 'point'));
        $this->assertNull(MapGeometryService::guess_type('Mountaineering school', 'point'));   // not "Mount …"
        $this->assertSame('approach', MapGeometryService::guess_type('Trail to the camp', 'line'));
    }

    public function test_link_resolution_fallbacks(): void
    {
        $a = fn ($id, $cat, $slug, $title, $pub = true) => [
            'id' => $id, 'category' => $cat, 'url_title' => $slug, 'published' => $pub,
            'slug' => MapGeometryService::norm($slug), 'titles' => [MapGeometryService::norm($title)],
        ];
        $index = collect([
            $a(1, 'outdoor', 'Climbing_In_Katskhi_(Chiatura)', 'Climbing In Katskhi (Chiatura)'),
            $a(2, 'outdoor', 'Climbing_In_Kutaisi(Choma)', 'Climbing In Kutaisi (Choma)'),
            $a(3, 'indoor', 'S.K.Lucky', 'S.K.Lucky'),
            $a(4, 'outdoor', 'Climbing_In_Birtvisi', 'Climbing In Birtvisi'),
            $a(5, 'outdoor', 'climbing_in_old', 'Old', false),
        ]);
        $url = fn ($p) => 'https://climbing.ge/' . $p;

        $this->assertSame(4, MapGeometryService::resolve_url($url('outdoor/climbing_in_birtvisi'), $index));    // 1. case-insensitive
        $this->assertSame(1, MapGeometryService::resolve_url($url('outdoor/climbing_in_katskhi_chiatura'), $index)); // 3. punctuation
        $this->assertSame(1, MapGeometryService::resolve_url($url('ka/outdoor/Climbing_In_Katskhi_%28Chiatura%29'), $index));
        $this->assertSame(3, MapGeometryService::resolve_url($url('indoor/climbing_in_s.k.lucky'), $index));    // 4. containment
        $this->assertNull(MapGeometryService::resolve_url($url('ice/climbing_in_s.k.lucky'), $index));          // other category
        $this->assertNull(MapGeometryService::resolve_url($url('outdoor/climbing'), $index));                   // fits several
        $this->assertNull(MapGeometryService::resolve_url($url('outdoor/climbing_in_old_x'), $index));          // drafts only match exactly

        $this->assertSame(2, MapGeometryService::resolve_name('Climbing in Kutaisi', $index));                  // 5. prefix
        $this->assertSame(4, MapGeometryService::resolve_name('Climbing in Birtvisi', $index));
        $this->assertNull(MapGeometryService::resolve_name('Arsha camp', $index));
        $this->assertNull(MapGeometryService::resolve_name('Climbing in', $index));                             // fits several
    }

    public function test_site_data_returns_home_map_features(): void
    {
        $kml = <<<'KML'
<?xml version="1.0" encoding="UTF-8"?>
<kml xmlns="http://www.opengis.net/kml/2.2"><Document><Folder><name>Shop</name>
  <Placemark><name>Mplus</name><Point><coordinates>44.77,41.72,0</coordinates></Point></Placemark>
  <Placemark><name>The North Face</name><Point><coordinates>44.78,41.71,0</coordinates></Point></Placemark>
</Folder></Document></kml>
KML;
        Http::fake(['www.google.com/maps/d/kml*' => Http::response($kml, 200)]);
        Queue::fake();
        $site = \App\Models\Site::first();
        $this->assertNotNull($site);
        $site->map = '<iframe src="https://www.google.com/maps/d/embed?mid=SITEMID1234567890abc"></iframe>';
        $site->latitude = null; $site->longitude = null;
        $site->save();
        $this->assertNull(MapGeometryService::import_record($site->fresh())['error']);

        $d = $this->getJson('/api/get_site_data/get_site_locale_data_for_site/en', self::H)->assertOk()->json('global_data');
        $this->assertCount(2, $d['map_features']);
        $this->assertSame('shop', $d['map_features'][0]['type']);
        $this->assertIsFloat($d['latitude']);
        $this->assertIsInt($d['map_features'][0]['id']);

        $lean = $this->getJson('/api/get_site_data/get_site_locale_data_for_site/en?map_features=0', self::H)->assertOk()->json('global_data');
        $this->assertArrayNotHasKey('map_features', $lean);                        // the website's boot call
    }
}
