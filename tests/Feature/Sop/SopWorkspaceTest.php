<?php

namespace Tests\Feature\Sop;

use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SopWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->authenticateSuperAdmin();
    }

    public function test_draf_sop_starts_with_saved_drafts_and_keeps_submission_in_the_editor(): void
    {
        $response = $this->get(route('pengelolaan.draf-sop'));

        $response->assertOk()
            ->assertSee('data-page-mode="draft"', false)
            ->assertSeeHtmlInOrder([
                '<header class="page-header app-page-header">',
                'Draf SOP</h1>',
                'aria-label="Breadcrumb"',
                'id="newDraftBtn"',
                '</header>',
                'id="draftListView"',
                'Draf tersimpan',
                'id="draftList"',
                'id="draftEditorView" hidden',
                'id="backToDrafts"',
                'Formulir SOP',
                'id="fields"',
                'id="submitSopBtn"',
                'Pratinjau PDF',
                'id="paper"',
            ])
            ->assertSee('id="submissionDialog"', false)
            ->assertSeeText('Pilih Reviewer dan Establisher')
            ->assertDontSee('id="saveDraftBtn"', false)
            ->assertDontSee('id="draftHistory"', false)
            ->assertDontSee('id="draftBackups"', false)
            ->assertSee(asset('modul-sop-pdf/blade-sop.css'), false)
            ->assertSee(asset('modul-sop-pdf/blade-sop.js'), false);

        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $this->assertNotNull($document->querySelector('#submissionForm select[name="reviewers"][multiple][required][data-limit="10"]'));
        $this->assertNotNull($document->querySelector('#submissionForm select[name="establishers"][multiple][required][data-limit="1"]'));
        $this->assertNotNull($document->querySelector('#submissionForm input[name="visibility"][type="hidden"][value="Public"]'));
        $this->assertNotNull($document->querySelector('#submissionForm input[data-private-visibility][type="checkbox"]:not([checked])'));
    }

    public function test_dalam_pengajuan_starts_in_the_preview_workspace(): void
    {
        $response = $this->get(route('pengelolaan.dalam-pengajuan'));

        $response->assertOk()
            ->assertSee('data-page-mode="partinjau"', false)
            ->assertDontSee('id="fields"', false)
            ->assertDontSee('id="paper"', false)
            ->assertDontSee('id="large"', false)
            ->assertDontSee('id="approvalConfirmDialog"', false)
            ->assertDontSee('id="reviewListBody"', false)
            ->assertDontSeeText('Kembalikan untuk revisi')
            ->assertDontSeeText('Buka Draf SOP')
            ->assertSeeHtmlInOrder([
                'Dalam Pengajuan</h1>',
                'Pratinjau</h2>',
                'id="partinjau-search"',
                'id="partinjau-list"',
                'Preview PDF</h2>',
                'Tracking</h2>',
            ]);

        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $this->assertNotNull($document->querySelector('#partinjau-list [data-partinjau-results]'));
        $this->assertSame(1, $document->querySelectorAll('[data-partinjau-preview]')->length);
        $this->assertNotNull($document->querySelector('[data-partinjau-preview-pane] [data-partinjau-approval]'));

        $this->withSession(['locale' => 'en'])->get(route('pengelolaan.dalam-pengajuan'))
            ->assertOk()->assertSeeHtml('id="partinjau-title">Preview</h2>');
    }

    public function test_old_revision_page_redirects_to_submissions(): void
    {
        $this->get(route('pengelolaan.perlu-revisi'))
            ->assertRedirect(route('pengelolaan.dalam-pengajuan'));
    }
}
