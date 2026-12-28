<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_the_full_sidebar_without_signing_in(): void
    {
        $response = $this->get(route('dashboard'));

        $response->assertOk()
            ->assertSeeText('Masuk untuk melihat ringkasan SOP')
            ->assertDontSee('data-sop-count=', false)
            ->assertDontSeeText('Tugas Saya')
            ->assertDontSeeText('Buat SOP')
            ->assertDontSeeText('Draf Unit')
            ->assertDontSeeText('Antrean Supervisor')
            ->assertDontSeeText('Pemeriksaan SOP')
            ->assertDontSeeText('Aktivitas Admin')
            ->assertDontSee('action="'.route('account.logout').'"', false)
            ->assertSeeTextInOrder([
                'Beranda',
                'Pengelolaan SOP',
                'Draf SOP',
                'Dalam Pengajuan',
                'Pustaka SOP',
                'Daftar SOP',
                'Verifikasi Dokumen',
                'Cek Status SOP',
                'Periksa PDF',
                'Administrasi',
                'Pengguna',
                'Aturan Penomoran',
                'Log Aktivitas',
            ])
            ->assertSeeHtmlInOrder([
                'id="sidebar-nav"',
                '<a ',
                'href="'.route('dashboard').'"',
                'aria-current="page"',
                'Beranda',
            ]);
    }

    public function test_dashboard_has_a_sidebar_visibility_toggle_in_the_header(): void
    {
        $response = $this->get(route('dashboard'));

        $response->assertOk()->assertSeeHtmlInOrder([
            '<aside ',
            'id="app-sidebar"',
            'id="sidebar-nav"',
            '</aside>',
            '<header ',
            'id="sidebar-toggle"',
            'aria-controls="app-sidebar"',
            'aria-expanded="true"',
            'id="app-theme-toggle"',
            'id="theme-moon"',
            'id="theme-sun"',
            '</header>',
            '<main ',
            'id="app-main"',
        ])->assertDontSee('id="sidebar-position"', false);
    }

    public function test_draf_sop_marks_the_draft_link_as_current(): void
    {
        $this->authenticateSuperAdmin();
        $response = $this->get(route('pengelolaan.draf-sop'));

        $response->assertOk()
            ->assertSeeHtmlInOrder([
                'Pengelolaan SOP',
                'href="'.route('pengelolaan.draf-sop').'"',
                'aria-current="page"',
                'Draf SOP',
                'href="'.route('pengelolaan.dalam-pengajuan').'"',
                'Dalam Pengajuan',
            ])->assertDontSeeText('Perlu Revisi');
    }

    public function test_simulation_and_audit_pages_are_removed(): void
    {
        $this->authenticateSuperAdmin();

        $this->get(route('admin.users.index'))->assertOk()->assertDontSeeText('Akun Simulasi');
        $this->get(route('account.login'))->assertOk()->assertDontSeeText('Masuk ke Simulasi SOP');
        $this->get('/administrasi/pengguna/simulasi')->assertNotFound();
        $this->get('/simulasi')->assertNotFound();
        $this->get('/audit/log-aktivitas')->assertNotFound();
    }

    public function test_draf_sop_breadcrumb_links_back_to_the_dashboard(): void
    {
        $this->authenticateSuperAdmin();
        $response = $this->get(route('pengelolaan.draf-sop'));

        $response->assertOk()->assertSeeHtmlInOrder([
            'id="sidebar-nav"',
            '</nav>',
            'class="app-sidebar-logout"',
            'method="post" action="'.route('account.logout').'"',
            'data-confirm-title="Keluar dari akun?"',
            'data-confirm-label="Keluar" data-confirm-variant="danger" data-confirm-icon="warning"',
            'data-logout-countdown="3"',
            'name="_token"',
            'Keluar',
            '</aside>',
            'id="sidebar-toggle"',
            'id="app-page-tabs"',
            'id="sop-notification-menu"',
            'id="app-theme-toggle"',
            '<header class="page-header app-page-header">',
            'id="draftListHeading"',
            'aria-label="Breadcrumb"',
            '<a href="'.route('dashboard').'">Beranda</a>',
            '<span>Pengelolaan SOP</span>',
            '<span aria-current="page">Draf SOP</span>',
        ]);
    }

    public function test_each_submenu_opens_its_page_with_the_matching_breadcrumb(): void
    {
        $this->authenticateSuperAdmin();
        $dashboard = $this->get(route('dashboard'));

        foreach (config('sidebar') as $section => $items) {
            foreach ($items as $label => $name) {
                $dashboard->assertSee('href="'.route($name).'"', false);
                if ($name === 'admin.users.index') {
                    $this->get(route($name))->assertOk();

                    continue;
                }

                $this->get(route($name))->assertOk()->assertSeeHtmlInOrder([
                    'href="'.route($name).'"',
                    'aria-current="page"',
                    '>'.e($label).'</h1>',
                    'aria-label="Breadcrumb"',
                    '<span>'.e($section).'</span>',
                    '<span aria-current="page">'.e($label).'</span>',
                ]);
            }
        }
    }
}
