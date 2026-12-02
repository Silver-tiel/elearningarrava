<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\OrangtuaSiswa;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrangtuaModulAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    private function account(string $role, ?string $jenjang = null): User
    {
        $n = User::count() + 1;

        return User::create([
            'nama_pengguna' => 'Pengguna ' . $n,
            'email' => 'user' . $n . '@example.test',
            'password' => 'password',
            'kode_tipe_pengguna' => $role,
            'kode_jenjang' => $jenjang,
        ]);
    }

    private function module(string $jenjang = MasterReferensi::JENJANG_SD, string $status = 'Tersedia'): Modul
    {
        return Modul::create([
            'judul_modul' => 'Materi ' . $status . ' ' . $jenjang,
            'kode_jenjang' => $jenjang,
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'status_modul' => $status,
            'berkas_materi' => 'https://example.test/materi',
            'tipe_berkas' => 'tautan',
        ]);
    }

    public function test_parent_can_read_linked_child_module_and_return_to_the_same_child(): void
    {
        $parent = $this->account(MasterReferensi::PERAN_ORTU);
        $child = $this->account(MasterReferensi::PERAN_SISWA, MasterReferensi::JENJANG_SD);
        OrangtuaSiswa::create(['id_orangtua' => $parent->id_pengguna, 'id_siswa' => $child->id_pengguna]);
        $module = $this->module();

        $this->actingAs($parent)->get(route('modul.show', ['id' => $module->kode_modul, 'siswa_id' => $child->id_pengguna]))
            ->assertOk()
            ->assertSee('Portal Orang Tua')
            ->assertSee('hanya baca.')
            ->assertSee(route('orangtua.materi-pembelajaran', ['siswa_id' => $child->id_pengguna]), false)
            ->assertDontSee('id="btn-selesai"', false);

        $this->get(route('modul.show', $module->kode_modul))->assertOk();
    }

    public function test_admin_and_teacher_use_the_student_style_read_only_preview(): void
    {
        $module = $this->module();

        foreach ([MasterReferensi::PERAN_ADMIN, MasterReferensi::PERAN_GURU] as $role) {
            $this->actingAs($this->account($role))
                ->get(route('modul.show', $module->kode_modul))
                ->assertOk()
                ->assertSee('Mode Pratinjau')
                ->assertSee('Ringkasan Modul')
                ->assertSee($module->judul_modul)
                ->assertSee('Pratinjau baca saja');
        }
    }

    public function test_parent_cannot_read_drafts_other_levels_or_unlinked_children(): void
    {
        $parent = $this->account(MasterReferensi::PERAN_ORTU);
        $child = $this->account(MasterReferensi::PERAN_SISWA, MasterReferensi::JENJANG_SD);
        $otherChild = $this->account(MasterReferensi::PERAN_SISWA, MasterReferensi::JENJANG_SD);
        OrangtuaSiswa::create(['id_orangtua' => $parent->id_pengguna, 'id_siswa' => $child->id_pengguna]);
        $this->actingAs($parent);

        $this->get(route('modul.show', $this->module(MasterReferensi::JENJANG_SD, 'Draf')->kode_modul))->assertForbidden();
        $this->get(route('modul.show', $this->module(MasterReferensi::JENJANG_SMP)->kode_modul))->assertForbidden();
        $module = $this->module();
        $this->get(route('modul.show', ['id' => $module->kode_modul, 'siswa_id' => $otherChild->id_pengguna]))->assertForbidden();
        $this->actingAs($this->account(MasterReferensi::PERAN_ORTU))->get(route('modul.show', $module->kode_modul))->assertForbidden();
        $this->app['auth']->guard()->logout();
        $this->get(route('modul.show', $module->kode_modul))->assertRedirect(route('login'));
    }

    public function test_parent_list_only_shows_published_modules_for_selected_child(): void
    {
        $parent = $this->account(MasterReferensi::PERAN_ORTU);
        $child = $this->account(MasterReferensi::PERAN_SISWA, MasterReferensi::JENJANG_SD);
        OrangtuaSiswa::create(['id_orangtua' => $parent->id_pengguna, 'id_siswa' => $child->id_pengguna]);
        $visible = $this->module();
        $draft = $this->module(MasterReferensi::JENJANG_SD, 'Draf');
        $other = $this->module(MasterReferensi::JENJANG_SMP);

        $this->actingAs($parent)->get(route('orangtua.materi-pembelajaran', ['siswa_id' => $child->id_pengguna]))
            ->assertOk()
            ->assertSee($visible->judul_modul)
            ->assertDontSee($draft->judul_modul)
            ->assertDontSee($other->judul_modul)
            ->assertSee(route('modul.show', ['id' => $visible->kode_modul, 'siswa_id' => $child->id_pengguna]), false);
    }
}
