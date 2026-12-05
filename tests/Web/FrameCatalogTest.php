<?php

use App\Enums\FrameLayer;
use App\Enums\FrameOptionKind;
use App\Enums\FrameOrientation;
use App\Enums\FrameVariant;
use App\Jobs\ComposeFramePreviews;
use App\Models\Frame;
use App\Models\FrameLink;
use App\Models\FrameOption;
use App\Models\FramePage;
use Illuminate\Support\Facades\Queue;
use Tests\BrowserPage;

beforeEach(function () {
    Queue::fake([ComposeFramePreviews::class]);
});

/**
 * A published frame with a background for each variant asked, and its images
 * composed.
 *
 * @param  list<FrameVariant>  $variants
 */
function browsableFrame(string $name, FrameOrientation $orientation, array $variants): Frame
{
    $frame = Frame::factory()->published()->create([
        'name' => $name,
        'orientation' => $orientation,
        'width' => $orientation === FrameOrientation::Portrait ? 1200 : 1800,
        'height' => $orientation === FrameOrientation::Portrait ? 1800 : 1200,
    ]);

    foreach ($variants as $position => $variant) {
        $page = FramePage::factory()->for($frame)->downloaded("frames/{$frame->id}-{$variant->value}")->create(['position' => $position]);
        $frame->assignPage(FrameLayer::Background, $variant, $page);
        $frame->forceFill([
            Frame::thumbnailColumn($variant) => "frames/{$frame->uuid}/{$variant->value}-composed-thumb.webp",
            Frame::previewColumn($variant) => "frames/{$frame->uuid}/{$variant->value}-composed.webp",
        ])->save();
    }

    return $frame;
}

/**
 * Put these options on a frame in place of the ones of their lists the
 * factory gave it.
 */
function classifyFrame(Frame $frame, FrameOption ...$options): void
{
    foreach ($options as $option) {
        $current = $frame->options($option->kind);
        $current->detach($current->pluck('frame_options.id')->all());
        $frame->addOption($option->kind, $option->id);
    }
}

it('shows the frames of the booth first, the others as adaptable, in the version asked', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);
    $both = browsableFrame('Arche dorée', FrameOrientation::Portrait, [FrameVariant::Single, FrameVariant::Quad]);
    $quadOnly = browsableFrame('Douceur rose', FrameOrientation::Portrait, [FrameVariant::Quad]);
    $landscape = browsableFrame('Nuit étoilée', FrameOrientation::Landscape, [FrameVariant::Single]);

    $page = browserPage(fn () => visit($link->publicUrl()));
    skipWizard($page);

    $page->assertSee('Le cadre de vos photos')
        ->assertSeeIn('[data-frames-count]', '3')
        ->assertSeeIn('[data-frames-adaptable]', 'Aussi adaptables à votre borne')
        ->assertSeeIn('[data-frames-adaptable]', 'Ces modèles ont été créés au format paysage')
        ->assertSeeIn('[data-frames-adaptable]', 'Nuit étoilée')
        ->assertDontSeeIn('[data-frames-adaptable]', 'Arche dorée')
        ->assertPresent("[data-frame=\"{$both->uuid}\"] [data-frame-preview=\"x1\"]")
        // Only the four-photo version exists: it shows whatever the toggle says.
        ->assertPresent("[data-frame=\"{$quadOnly->uuid}\"] [data-frame-preview=\"x4\"]")
        ->click('4 photos')
        ->assertPresent("[data-frame=\"{$both->uuid}\"] [data-frame-preview=\"x4\"]")
        ->assertPresent("[data-frame=\"{$landscape->uuid}\"] [data-frame-preview=\"x1\"]")
        ->assertNoJavaScriptErrors();
});

it('tells the client when no frame is published yet', function () {
    $page = browserPage(fn () => visit(FrameLink::factory()->create()->publicUrl()));

    $page->assertSee('Les cadres arrivent bientôt')
        ->assertMissing('[data-frames-count]')
        ->assertNoJavaScriptErrors();
});

/**
 * Read a value back until it is the one expected. A heart shows at once and
 * reaches the server after; the page keeps running between two reads, so
 * the request is served meanwhile.
 */
function expectEventually(BrowserPage $page, Closure $value, mixed $expected): void
{
    for ($attempt = 0; $attempt < 50 && $value() !== $expected; $attempt++) {
        $page->wait(0.1);
    }

    expect($value())->toBe($expected);
}

/**
 * Close the questionnaire that opens at each visit.
 */
function skipWizard(BrowserPage $page): void
{
    $page->click('[data-frame-wizard] >> text=Voir tous les cadres');
}

/**
 * Three frames to filter: a wedding in sage, a bohemian birthday in sage, an
 * elegant wedding in navy. A fourth event nobody carries stays off the bar.
 */
function filterableFrames(): array
{
    $option = fn (FrameOptionKind $kind, string $label, ?string $hex = null) => FrameOption::factory()->create(['kind' => $kind, 'label' => $label, 'hex' => $hex]);
    $wedding = $option(FrameOptionKind::Category, 'Mariage');
    $birthday = $option(FrameOptionKind::Category, 'Anniversaire');
    $option(FrameOptionKind::Category, 'Baptême');
    $sage = $option(FrameOptionKind::Color, 'Vert sauge', '#8a9b7a');
    $navy = $option(FrameOptionKind::Color, 'Bleu marine', '#1f3349');
    $boho = $option(FrameOptionKind::Theme, 'Bohème');
    $elegant = $option(FrameOptionKind::Theme, 'Élégant');

    $make = function (string $name, $category, $color, $theme) {
        $frame = browsableFrame($name, FrameOrientation::Portrait, [FrameVariant::Single]);
        classifyFrame($frame, $category, $color, $theme);

        return $frame;
    };

    return [
        $make('Eucalyptus', $wedding, $sage, $boho),
        $make('Confettis', $birthday, $sage, $boho),
        $make('Arche dorée', $wedding, $navy, $elegant),
    ];
}

it('filters by event, colour and theme combined, and resets', function () {
    filterableFrames();
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);

    $page = browserPage(fn () => visit($link->publicUrl()));
    skipWizard($page);

    $page->assertSeeIn('[data-frames-count]', '3')
        ->assertDontSee('Baptême')
        ->click('[data-frames-filters] >> text=Mariage')
        ->assertSeeIn('[data-frames-count]', '2')
        ->assertDontSee('Confettis')
        ->click('[data-frames-filters] >> text=Couleur')
        ->click('[role=menuitemradio] >> text=Vert sauge')
        ->assertSeeIn('[data-frames-count]', '1')
        ->assertSee('Eucalyptus')
        ->assertDontSee('Arche dorée')
        ->click('[data-frames-filters] >> text=Ambiance')
        ->assertPresent('[role=menu]')
        ->click('[role=menuitemradio] >> text=Élégant')
        ->assertSee('Aucun cadre pour ces filtres')
        ->click('Voir tous les cadres')
        ->assertSeeIn('[data-frames-count]', '3')
        ->assertSee('Confettis')
        ->assertNoJavaScriptErrors();
});

it('filters from the sheet on a phone', function () {
    filterableFrames();
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);

    $page = browserPage(fn () => visit($link->publicUrl()));
    skipWizard($page);

    $page->resize(390, 844)
        ->assertSeeIn('[data-frames-count-compact]', '3 cadres')
        ->click('button >> text=Filtres')
        ->click('[role=dialog] [aria-label="Vert sauge"]')
        ->assertSeeIn('[role=dialog]', 'Voir 2 cadres')
        ->click('Voir 2 cadres')
        ->assertSeeIn('[data-filters-badge]', '1')
        ->assertSeeIn('[data-frames-count-compact]', '2 cadres')
        ->assertDontSee('Arche dorée')
        ->assertNoJavaScriptErrors();
});

it('opens a frame large, with its missing version said, and goes through the frames shown', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);
    $quadOnly = browsableFrame('Douceur rose', FrameOrientation::Portrait, [FrameVariant::Quad]);
    $landscape = browsableFrame('Nuit étoilée', FrameOrientation::Landscape, [FrameVariant::Single]);

    $page = browserPage(fn () => visit($link->publicUrl()));
    skipWizard($page);

    $page->click('[aria-label="Voir Douceur rose en grand"]')
        ->assertPresent("[data-frame-viewer=\"{$quadOnly->uuid}\"]")
        ->assertSeeIn('.pswp__counter', '1 / 2')
        ->assertSee('Ce modèle n\'existe qu\'en 4 photos')
        ->assertDontSeeIn('.pswp', 'adapté au format')
        ->assertPresent('.pswp[data-viewer-ready]')
        ->keys('.pswp', 'ArrowRight')
        ->assertPresent("[data-frame-viewer=\"{$landscape->uuid}\"]")
        ->assertSeeIn('.pswp', 'Modèle paysage, adapté au format portrait de votre borne')
        ->keys('.pswp', 'Escape')
        ->assertMissing('[data-frame-viewer]')
        ->assertNoJavaScriptErrors();
});

it('brings the other version to the front, and closes on a click beside the frames', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);
    browsableFrame('Arche dorée', FrameOrientation::Portrait, [FrameVariant::Single, FrameVariant::Quad]);

    $page = browserPage(fn () => visit($link->publicUrl()));
    skipWizard($page);

    $page->click('[aria-label="Voir Arche dorée en grand"]')
        ->assertPresent('.pswp [data-viewer-variant="x1"][aria-pressed="true"]')
        ->click('.pswp [data-viewer-variant="x4"]')
        ->assertPresent('.pswp [data-viewer-variant="x4"][aria-pressed="true"]')
        ->assertPresent('.pswp [data-viewer-variant="x1"][aria-pressed="false"]');

    $page->script("document.querySelector('.pswp [data-viewer-stage]').click()");

    $page->assertMissing('[data-frame-viewer]')
        ->assertNoJavaScriptErrors();
});

it('shows one version at a time on a phone, with a toggle', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);
    browsableFrame('Arche dorée', FrameOrientation::Portrait, [FrameVariant::Single, FrameVariant::Quad]);

    $page = browserPage(fn () => visit($link->publicUrl()));
    skipWizard($page);

    $page->resize(390, 844)
        ->click('[aria-label="Voir Arche dorée en grand"]')
        ->assertPresent('.pswp [data-viewer-variant="x1"]')
        ->assertMissing('.pswp [data-viewer-variant="x4"]')
        ->click('[aria-label="Voir la version 4 photos"]')
        ->assertPresent('.pswp [data-viewer-variant="x4"]')
        ->assertMissing('.pswp [data-viewer-variant="x1"]')
        ->assertNoJavaScriptErrors();
});

it('hearts frames from the cards and the viewer, keeps them, and filters on them', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);
    $arche = browsableFrame('Arche dorée', FrameOrientation::Portrait, [FrameVariant::Single]);
    $douceur = browsableFrame('Douceur rose', FrameOrientation::Portrait, [FrameVariant::Single]);

    $page = browserPage(fn () => visit($link->publicUrl()));
    skipWizard($page);

    $page->click('[data-frames-filters] [aria-pressed] >> text=Favoris')
        ->assertSee('Pas encore de favoris')
        ->click('Voir tous les cadres')
        ->click('[aria-label="Ajouter Arche dorée aux favoris"]')
        ->assertPresent('[aria-label="Retirer Arche dorée des favoris"][aria-pressed="true"]')
        ->assertSeeIn('[data-favorites-bar]', '1 favori')
        ->assertSeeIn('[data-frames-filters]', 'Favoris (1)')
        ->click('[aria-label="Voir Douceur rose en grand"]')
        ->click('.pswp >> text=Ajouter aux favoris')
        ->assertSeeIn('.pswp', 'Dans mes favoris')
        ->assertPresent('.pswp[data-viewer-ready]')
        ->keys('.pswp', 'Escape')
        ->assertSeeIn('[data-favorites-bar]', '2 favoris');

    expectEventually($page, fn () => $link->favoriteFrames()->pluck('uuid')->all(), [$arche->uuid, $douceur->uuid]);

    $page->click('[aria-label="Retirer Douceur rose des favoris"]')
        ->click('[data-frames-filters] >> text=Favoris (1)')
        ->assertSeeIn('[data-frames-count]', '1')
        ->assertDontSee('Douceur rose')
        ->assertNoJavaScriptErrors();

    expectEventually($page, fn () => $link->favoriteFrames()->pluck('uuid')->all(), [$arche->uuid]);
});

it('keeps showing a frame unhearted in the viewer while only the favourites are shown', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);
    $arche = browsableFrame('Arche dorée', FrameOrientation::Portrait, [FrameVariant::Single]);
    $douceur = browsableFrame('Douceur rose', FrameOrientation::Portrait, [FrameVariant::Single]);
    $link->favoriteFrames()->attach([$arche->id, $douceur->id]);

    $page = browserPage(fn () => visit($link->publicUrl()));
    skipWizard($page);

    $page->click('[data-frames-filters] >> text=Favoris (2)')
        ->click('[aria-label="Voir Arche dorée en grand"]')
        ->assertPresent('.pswp[data-viewer-ready]')
        ->click('.pswp >> text=Dans mes favoris')
        ->assertSeeIn('.pswp', 'Ajouter aux favoris')
        ->keys('.pswp', 'ArrowRight')
        ->assertPresent("[data-frame-viewer=\"{$douceur->uuid}\"]")
        ->keys('.pswp', 'ArrowLeft')
        ->assertPresent("[data-frame-viewer=\"{$arche->uuid}\"]")
        ->assertPresent('.pswp__item img[alt^="Arche dorée"]')
        ->assertNoJavaScriptErrors();
});

it('filters on the hearts from the phone bar, and hides the favourites bar behind the sheet', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);
    $link->favoriteFrames()->attach(browsableFrame('Arche dorée', FrameOrientation::Portrait, [FrameVariant::Single]));
    browsableFrame('Douceur rose', FrameOrientation::Portrait, [FrameVariant::Single]);

    $page = browserPage(fn () => visit($link->publicUrl()));
    skipWizard($page);

    $page->resize(390, 844)
        ->assertPresent('[data-favorites-bar]:not([inert])')
        ->click('[aria-label="Favoris (1)"]')
        ->assertSeeIn('[data-frames-count-compact]', '1 cadre')
        ->assertSeeIn('[data-filters-badge]', '1')
        ->click('button >> text=Filtres')
        ->assertPresent('[data-favorites-bar][inert]')
        ->assertNoJavaScriptErrors();
});

it('sends the studio the frame chosen in the viewer', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait, 'client_email' => 'camille@example.com']);
    $frame = browsableFrame('Arche dorée', FrameOrientation::Portrait, [FrameVariant::Single]);

    $page = browserPage(fn () => visit($link->publicUrl()));
    skipWizard($page);

    $page->click('[aria-label="Voir Arche dorée en grand"]')
        ->click('.pswp >> text=Choisir ce cadre')
        ->assertPresent('[role=tab][aria-selected="true"] >> text=Ce cadre')
        ->assertPresent("[data-send-frame=\"{$frame->uuid}\"]")
        ->assertValue('[data-send-panel] input[type=email]', 'camille@example.com')
        ->fill('[data-send-panel] textarea', 'Avec nos prénoms, Camille & Antoine.')
        ->click('[data-send-panel] >> text=Envoyer ce cadre')
        ->assertSee('Demande envoyée')
        ->assertSee('Nous vous répondrons à camille@example.com.')
        // The viewer fades out as the panel comes in.
        ->assertMissing('.pswp')
        ->assertNoJavaScriptErrors();

    $request = $link->requests()->sole();
    expect($request->mode->value)->toBe('one')
        ->and($request->comment)->toBe('Avec nos prénoms, Camille & Antoine.')
        ->and($request->frames->modelKeys())->toBe([$frame->id]);
});

it('forgets a turned down request once the panel is closed', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);
    $arche = browsableFrame('Arche dorée', FrameOrientation::Portrait, [FrameVariant::Single]);
    $link->favoriteFrames()->attach($arche);

    $page = browserPage(fn () => visit($link->publicUrl()));
    skipWizard($page);
    $page->assertPresent('[data-favorites-bar]:not([inert])');

    $arche->hide();

    $page->click('[data-favorites-bar] >> text=Envoyer au studio')
        ->click('[data-send-panel] >> text=Envoyer ce cadre')
        ->assertSeeIn('[data-send-note]', 'Un des cadres n’est plus proposé')
        ->click('[data-send-panel] [aria-label="Fermer"]')
        ->click('[data-favorites-bar] >> text=Envoyer au studio')
        ->assertPresent('[role=tab][aria-selected="true"] >> text=Mes favoris (1)')
        ->assertDontSeeIn('[data-send-note]', 'n’est plus proposé')
        ->assertNoJavaScriptErrors();

    expect($link->requests()->count())->toBe(0);
});

it('sends the favourites from their bar, and takes one out from the panel', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);
    $arche = browsableFrame('Arche dorée', FrameOrientation::Portrait, [FrameVariant::Single]);
    $douceur = browsableFrame('Douceur rose', FrameOrientation::Portrait, [FrameVariant::Single]);
    $link->favoriteFrames()->attach([$arche->id, $douceur->id]);

    $page = browserPage(fn () => visit($link->publicUrl()));
    skipWizard($page);

    $page->click('[data-favorites-bar] >> text=Envoyer au studio')
        ->assertPresent('[role=tab][aria-selected="true"] >> text=Mes favoris (2)')
        ->assertDontSeeIn('[data-send-panel] [role=tablist]', 'Ce cadre')
        ->assertSeeIn('[data-send-panel]', 'Envoyer 2 cadres')
        ->click('[aria-label="Retirer Douceur rose"]')
        ->assertMissing("[data-send-frame=\"{$douceur->uuid}\"]")
        ->click('[data-send-panel] >> text=Envoyer ce cadre')
        ->assertSee('Votre cadre est entre nos mains.')
        ->assertNoJavaScriptErrors();

    expect($link->requests()->sole()->frames->modelKeys())->toBe([$arche->id]);
    expectEventually($page, fn () => $link->favoriteFrames()->pluck('frames.id')->all(), [$arche->id]);
});

it('waits for what is missing before sending an idea of the client’s own, and closes on Escape', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);

    $page = browserPage(fn () => visit($link->publicUrl()));

    $page->click('text=Demander un cadre sur mesure')
        ->assertPresent('[role=tab][aria-selected="true"] >> text=Sur mesure')
        ->assertSeeIn('[data-send-note]', 'Décrivez votre idée de cadre.')
        ->assertDisabled('[data-send-panel] button >> text=Envoyer ma demande')
        ->fill('[data-send-panel] textarea', 'Bleu marine et or.')
        ->clear('[data-send-panel] input[type=email]')
        ->assertSeeIn('[data-send-note]', 'Indiquez un e-mail valide.')
        ->fill('[data-send-panel] input[type=email]', 'camille@example.com')
        ->assertEnabled('[data-send-panel] button >> text=Envoyer ma demande')
        ->keys('[data-send-panel] textarea', 'Escape')
        ->assertAttribute('[data-send-panel]', 'inert', '')
        ->assertNoJavaScriptErrors();

    expect($link->requests()->count())->toBe(0);
});

it('asks the event, themes and colours at each visit, then filters and ranks the frames', function () {
    $wedding = FrameOption::factory()->create(['kind' => FrameOptionKind::Category, 'label' => 'Mariage', 'help' => 'Cérémonie, cocktail, soirée']);
    $birthday = FrameOption::factory()->create(['kind' => FrameOptionKind::Category, 'label' => 'Anniversaire']);
    $boho = FrameOption::factory()->create(['kind' => FrameOptionKind::Theme, 'label' => 'Bohème']);
    $elegant = FrameOption::factory()->create(['kind' => FrameOptionKind::Theme, 'label' => 'Élégant']);
    $sage = FrameOption::factory()->create(['kind' => FrameOptionKind::Color, 'label' => 'Vert sauge', 'hex' => '#8a9b7a']);
    $navy = FrameOption::factory()->create(['kind' => FrameOptionKind::Color, 'label' => 'Bleu marine', 'hex' => '#1f3349']);
    $make = function (string $name, $category, $theme, $color) {
        $frame = browsableFrame($name, FrameOrientation::Portrait, [FrameVariant::Single]);
        classifyFrame($frame, $category, $theme, $color);

        return $frame;
    };
    // Made first, so the catalogue's own order puts it last: only the answers bring it to the front.
    $leafy = $make('Eucalyptus', $wedding, $boho, $sage);
    $classic = $make('Arche dorée', $wedding, $elegant, $navy);
    $make('Confettis', $birthday, $boho, $navy);
    $boho->update(['sample_frame_id' => $leafy->id]);
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);

    $page = browserPage(fn () => visit($link->publicUrl()));

    $page->assertSeeIn('[data-frame-wizard]', 'Quel est votre événement ?')
        ->assertSeeIn('[data-frame-wizard]', 'Cérémonie, cocktail, soirée')
        ->assertSeeIn('[data-wizard-count]', '3 cadres correspondent')
        ->assertSeeIn('[data-frame-wizard]', 'Passer')
        ->click('[data-frame-wizard] >> text=Mariage')
        ->assertSeeIn('[data-frame-wizard]', 'Quelle ambiance vous ressemble ?')
        ->assertSeeIn('[data-wizard-count]', '2 cadres correspondent')
        ->assertPresent('[data-frame-wizard] button[aria-pressed] >> text=Bohème')
        ->assertCount('[data-frame-wizard] img', 1)
        ->click('[data-frame-wizard] >> text=Bohème')
        ->click('[data-frame-wizard] >> text=Continuer')
        ->assertSeeIn('[data-frame-wizard]', 'Des couleurs en tête ?')
        ->click('[data-frame-wizard] >> text=Vert sauge')
        ->click('[data-frame-wizard] >> text=Voir mes cadres')
        ->assertSeeIn('[data-answers]', 'Mariage · Bohème · Vert sauge')
        ->assertSeeIn('[data-frames-count]', '2')
        ->assertDontSee('Confettis')
        ->assertPresent("[data-frame=\"{$leafy->uuid}\"] [data-recommended]")
        ->assertMissing("[data-frame=\"{$classic->uuid}\"] [data-recommended]")
        ->assertPresent("[data-frame=\"{$leafy->uuid}\"] + [data-frame=\"{$classic->uuid}\"]")
        ->click('[data-answers] >> text=Effacer')
        ->assertMissing('[data-answers]')
        ->assertMissing('[data-recommended]')
        ->assertNoJavaScriptErrors();
});

it('leaves the questionnaire on Escape without filtering', function () {
    browsableFrame('Arche dorée', FrameOrientation::Portrait, [FrameVariant::Single]);
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);

    $page = browserPage(fn () => visit($link->publicUrl()));

    $page->keys('[data-frame-wizard]', 'Escape')
        ->assertAttribute('[data-frame-wizard]', 'inert', '')
        ->assertMissing('[data-answers]')
        ->assertSeeIn('[data-frames-count]', '1')
        ->assertNoJavaScriptErrors();
});
