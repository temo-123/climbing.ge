<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** "N" of a new route, multi-pitch and pitch: 1 in an empty parent, else one after the last. */
class RouteNumberTest extends TestCase
{
    use DatabaseTransactions;

    private int $sector;
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] ??= 'climbing.test';
        $user = DB::table('users')->insertGetId(['name' => 'Route', 'surname' => 'Admin', 'email' => 'num-' . Str::random(10) . '@example.test', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'birthday' => '1990-01-01', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['route', 'mtp', 'mtp_pitch'] as $subject) {
            DB::table('user_permissions')->insert(['user_id' => $user, 'permission_id' => DB::table('permissions')->where(['subject' => $subject, 'action' => 'add'])->value('id')]);
        }
        $this->headers = ['Authorization' => 'Bearer ' . User::find($user)->createToken('t')->plainTextToken];
        $this->sector = DB::table('sectors')->insertGetId(['name' => 'Test', 'article_id' => DB::table('articles')->value('id')]);
    }

    private function add_route(array $data = []): int
    {
        $id = $this->postJson('/api/set_route/add_route', ['data' => $data + ['name' => '-', 'grade' => 'WI2', 'category' => 'ice climbing', 'sector_id' => $this->sector]], $this->headers)
            ->assertOk()->json('route_id');

        return (int) DB::table('routes')->where('id', $id)->value('num');
    }

    public function test_routes_are_numbered_from_one_and_continue_after_the_last(): void
    {
        $this->assertSame([1, 2], [$this->add_route(), $this->add_route()]);

        DB::table('routes')->where(['sector_id' => $this->sector, 'num' => 2])->update(['num' => 5]);
        $this->assertSame(6, $this->add_route());

        // a deleted route leaves a gap, never a repeated number
        DB::table('routes')->where(['sector_id' => $this->sector, 'num' => 1])->delete();
        $this->assertSame(7, $this->add_route(['num' => 99]));
    }

    public function test_old_routes_without_a_number_are_counted(): void
    {
        DB::table('routes')->insert([['name' => 'a', 'sector_id' => $this->sector], ['name' => 'b', 'sector_id' => $this->sector]]);
        $this->assertSame(3, $this->add_route());
    }

    public function test_multi_pitches_and_pitches_follow_the_same_rule(): void
    {
        $mtp = fn () => $this->postJson('/api/set_mtp/mtp_add', ['data' => ['name' => 'M', 'sector_id' => $this->sector, 'height' => 50, 'first_ascent' => null, 'author' => null]], $this->headers)->assertOk();
        $mtp();
        DB::table('mtps')->where('sector_id', $this->sector)->update(['num' => 5]);
        $mtp();
        $this->assertSame([5, 6], DB::table('mtps')->where('sector_id', $this->sector)->orderBy('id')->pluck('num')->all());

        $id = DB::table('mtps')->where('sector_id', $this->sector)->value('id');
        $pitch = fn () => $this->postJson('/api/set_mtp/set_mtp_pitch/mtp_pitch_add', ['data' => ['name' => 'P', 'mtp_id' => $id, 'grade' => '6a', 'category' => 'sport climbing'] + array_fill_keys(['or_grade', 'height', 'bolts', 'author', 'creation_data', 'first_ascent'], null)], $this->headers)->assertOk();
        $pitch();
        DB::table('mtp_pitchs')->where('mtp_id', $id)->update(['num' => 5]);
        $pitch();
        $this->assertSame([5, 6], DB::table('mtp_pitchs')->where('mtp_id', $id)->orderBy('id')->pluck('num')->all());
    }
}
