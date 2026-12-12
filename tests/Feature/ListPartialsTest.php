<?php

use App\Models\Business;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Js;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

// --- Helpers ---

function lstXhr(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest'];
}

function lstJsArg(string $html, string $function): mixed
{
    preg_match('/'.preg_quote($function, '/').'\((.*?)\)" /s', $html, $match);
    $argument = $match[1] ?? '';

    if (str_starts_with($argument, "JSON.parse('")) {
        return json_decode(json_decode('"'.substr($argument, 12, -2).'"'), true);
    }

    return json_decode($argument, true);
}

function lstErrors(array $messages): ViewErrorBag
{
    return (new ViewErrorBag)->put('default', new MessageBag($messages));
}

// --- Partial or full page ---

dataset('lst lists', [
    'public directory' => ['businesses.index', [], false, 'businesses.partials.list', 'businesses.index', 'businesses-list-container', '<div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">'],
    'public work profile directory' => ['businesses.index', ['view' => 'intrapreneur'], false, 'businesses.partials.list', 'businesses.index', 'businesses-list-container', '<div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">'],
    'admin users' => ['users.index', [], true, 'users.partials.list', 'users.index', 'users-list-container', '<div class="card overflow-x-auto !p-0">'],
    'admin businesses' => ['businesses.admin', [], true, 'businesses.admin.partials.list', 'businesses.admin.index', 'businesses-admin-list-container', '<div class="card overflow-x-auto !p-0">'],
    'admin work profiles' => ['businesses.admin', ['type' => 'intrapreneur'], true, 'businesses.admin.partials.list', 'businesses.admin.index', 'businesses-admin-list-container', '<div class="card overflow-x-auto !p-0">'],
    'admin testimonies' => ['uc-testimonies.admin', [], true, 'uc-testimonies.partials.list', 'uc-testimonies.admin', 'testimonies-list-container', '<div class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">'],
]);

test('each list answers an X-Requested-With request with its partial alone, as html that varies on the header', function (string $route, array $query, bool $asAdmin, string $partial, string $page, string $container, string $start) {
    withSqliteRegexp();
    if ($asAdmin) {
        $this->actingAs(User::factory()->admin()->create());
    }

    $response = $this->get(route($route, $query), lstXhr())->assertOk()->assertViewIs($partial);
    $html = $response->getContent();

    expect($response->headers->get('Content-Type'))->toBe('text/html; charset=utf-8')
        ->and($response->headers->get('Vary'))->toBe('X-Requested-With')
        ->and($html)->not->toContain('<html')
        ->and($html)->not->toContain('id="'.$container.'"')
        ->and($html)->not->toContain('x-ref="filterForm"')
        ->and($html)->not->toContain('toast-stack')
        ->and($html)->toStartWith($start);
})->with('lst lists');

test('without the header each list answers the full page, with the same partial inside its container', function (string $route, array $query, bool $asAdmin, string $partial, string $page, string $container) {
    withSqliteRegexp();
    if ($asAdmin) {
        $this->actingAs(User::factory()->admin()->create());
    }

    $fragment = trim($this->get(route($route, $query), lstXhr())->getContent());
    $response = $this->get(route($route, $query))->assertOk()->assertViewIs($page);
    $html = $response->getContent();

    expect($response->headers->get('Vary'))->toBeNull()
        ->and($html)->toStartWith('<!DOCTYPE html>')
        ->and(substr_count($html, 'id="'.$container.'"'))->toBe(1)
        ->and($html)->toContain($fragment)
        ->and(strpos($html, $fragment))->toBeGreaterThan(strpos($html, 'id="'.$container.'"'));
})->with('lst lists');

test('each list partial keeps the private no-cache header of the full page, so no shared cache stores it', function (string $route, array $query, bool $asAdmin) {
    withSqliteRegexp();
    if ($asAdmin) {
        $this->actingAs(User::factory()->admin()->create());
    }

    $partial = $this->get(route($route, $query), lstXhr())->assertOk();
    $page = $this->get(route($route, $query))->assertOk();

    expect($partial->headers->get('Cache-Control'))->toBe('no-cache, private')
        ->and($partial->headers->get('Cache-Control'))->toBe($page->headers->get('Cache-Control'))
        ->and($partial->headers->get('Expires'))->toBeNull();
})->with('lst lists');

test('the directory partial draws each card for the kind of list it was asked for', function () {
    $owner = User::factory()->create(['name' => 'Owner Person']);
    Business::factory()->for($owner)->approved()->create(['name' => 'Kopi Senja', 'city' => 'Surabaya']);
    Company::factory()->for($owner)->approved()->create(['name' => 'PT Sinar', 'position' => 'Lead Engineer', 'job_description' => 'Builds the payments platform.']);

    $ventures = $this->get(route('businesses.index'), lstXhr())->assertViewIs('businesses.partials.list')->getContent();
    $profiles = $this->get(route('businesses.index', ['view' => 'intrapreneur']), lstXhr())->assertViewIs('businesses.partials.list')->getContent();

    expect($ventures)->toContain('<i class="bi bi-geo-alt" aria-hidden="true"></i> Surabaya')
        ->not->toContain('bi-person-badge')
        ->and($profiles)->toContain('<i class="bi bi-person-badge" aria-hidden="true"></i> Lead Engineer')
        ->toContain('Builds the payments platform.')
        ->not->toContain('bi-geo-alt');
});

test('a json request without X-Requested-With still gets the full html page, not the partial', function () {
    withSqliteRegexp();

    $this->getJson(route('businesses.index'))->assertOk()->assertViewIs('businesses.index')->assertHeader('Content-Type', 'text/html; charset=utf-8');

    $this->actingAs(User::factory()->admin()->create());
    $this->getJson(route('users.index'))->assertOk()->assertViewIs('users.index');
    $this->getJson(route('businesses.admin'))->assertOk()->assertViewIs('businesses.admin.index');
    $this->getJson(route('uc-testimonies.admin'))->assertOk()->assertViewIs('uc-testimonies.admin');
});

test('the X-Requested-With switch reacts to the exact header value only', function () {
    $this->get(route('businesses.index'), ['X-Requested-With' => 'fetch'])->assertViewIs('businesses.index');
    $this->get(route('businesses.index'), ['X-Requested-With' => 'xmlhttprequest'])->assertViewIs('businesses.index');
    $this->get(route('businesses.index'), ['X-Requested-With' => ''])->assertViewIs('businesses.index');
    $this->get(route('businesses.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertViewIs('businesses.partials.list');
});

test('a list request from the fetch helper answers json errors to a guest and to a student, as production shows them', function (string $route) {
    config(['app.debug' => false]);
    $fetch = lstXhr() + ['Accept' => '*/*'];

    $this->get(route($route), $fetch)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);

    $this->actingAs(User::factory()->create())->get(route($route), $fetch)
        ->assertForbidden()->assertExactJson(['message' => 'Only admins can open this page.']);
})->with(['users.index', 'businesses.admin', 'uc-testimonies.admin']);

// --- The page shells the list scripts hook into ---

test('the list pages carry the marker, Alpine component, filter form and pagination listener their scripts read', function () {
    withSqliteRegexp();

    $directory = $this->get(route('businesses.index'))->getContent();
    expect($directory)
        ->toContain('<div data-business-directory x-data="businessDirectory(')
        ->toContain('<form x-ref="filterForm" action="'.route('businesses.index').'" method="GET" class="" @submit.prevent="updateList()" @ajax-pagination.window="paginate($event.detail.url)">')
        ->toContain('<input type="hidden" name="view" :value="viewType">')
        ->toContain('<div id="businesses-list-container" x-ref="container" class="min-h-[24rem] transition-opacity" :class="{ \'pointer-events-none opacity-60\': isLoading }" aria-live="polite">')
        ->toContain('<a href="'.route('businesses.index', ['view' => 'entrepreneur']).'" @click.prevent="updateType(\'entrepreneur\', $el.href)"')
        ->toContain('<a href="'.route('businesses.index', ['view' => 'intrapreneur']).'" @click.prevent="updateType(\'intrapreneur\', $el.href)"');

    $this->actingAs(User::factory()->admin()->create());

    expect($this->get(route('users.index'))->getContent())
        ->toContain('<div data-user-admin data-stats-url="/admin/users/stats" @start-import.window="showImportModal = false" @close-import-modal.window="showImportModal = false" x-data="userAdminList">')
        ->toContain('<form x-ref="filterForm" action="'.route('users.index').'" method="GET" class="card mb-6 space-y-3" @submit.prevent="updateList()" @ajax-pagination.window="paginate($event.detail.url)">')
        ->toContain('<div id="users-list-container" x-ref="container" :class="{ \'pointer-events-none opacity-50\': isSubmitting }" aria-live="polite">');

    expect($this->get(route('businesses.admin', ['type' => 'intrapreneur']))->getContent())
        ->toContain('<div data-business-admin @start-import.window="showImportModal = false" @close-import-modal.window="showImportModal = false" data-view-type="intrapreneur" x-data="businessAdminList" x-init="viewType = $el.dataset.viewType || \'entrepreneur\'">')
        ->toContain('<form x-ref="filterForm" action="'.route('businesses.admin').'" method="GET" class="card mb-6 space-y-3" @submit.prevent="updateList()" @ajax-pagination.window="paginate($event.detail.url)">')
        ->toContain('<div id="businesses-admin-list-container" x-ref="container" :class="{ \'pointer-events-none opacity-50\': isSubmitting }" aria-live="polite">');

    expect($this->get(route('businesses.admin', ['type' => 'anything']))->getContent())->toContain('data-view-type="entrepreneur"');

    expect($this->get(route('uc-testimonies.admin'))->getContent())
        ->toContain('<div data-testimony-admin x-data="testimonyAdminList">')
        ->toContain('<form x-ref="filterForm" action="'.route('uc-testimonies.admin').'" method="GET" class="card mb-6 space-y-3" @submit.prevent="updateList()" @ajax-pagination.window="paginate($event.detail.url)">')
        ->toContain('<div id="testimonies-list-container" x-ref="container" :class="{ \'pointer-events-none opacity-50\': isSubmitting }" aria-live="polite">');
});

// --- Pagination inside the partials ---

test('the admin lists page ten users, ten businesses and twelve testimonies, keeping the query in the links', function () {
    withSqliteRegexp();
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create(['name' => 'Owner Person']);
    foreach (range(1, 12) as $i) {
        User::factory()->create(['name' => "Pager {$i}", 'testimony' => "Testimony number {$i}"]);
        Business::factory()->for($owner)->approved()->create(['name' => "Pager Biz {$i}"]);
    }
    User::factory()->create(['name' => 'Pager 13', 'testimony' => 'Testimony number 13']);

    $this->actingAs($admin);

    expect($this->get(route('users.index', ['search' => 'Pager']), lstXhr())->getContent())
        ->toContain('Showing 1 to 10 of 13')
        ->toContain('<a href="'.url('/admin/users').'?search=Pager&amp;page=2" rel="next"');

    expect($this->get(route('businesses.admin', ['search' => 'Pager', 'type' => 'entrepreneur']), lstXhr())->getContent())
        ->toContain('Showing 1 to 10 of 12')
        ->toContain('<a href="'.url('/admin/business').'?search=Pager&amp;type=entrepreneur&amp;page=2" rel="next"');

    expect($this->get(route('uc-testimonies.admin', ['search' => 'Testimony']), lstXhr())->getContent())
        ->toContain('Showing 1 to 12 of 13')
        ->toContain('<a href="'.url('/admin/testimonies').'?search=Testimony&amp;page=2" rel="next"');
});

test('a single page keeps an empty pagination wrapper on three lists, while the admin business list drops it', function () {
    withSqliteRegexp();
    $this->actingAs(User::factory()->admin()->create());

    expect($this->get(route('businesses.index'), lstXhr())->getContent())->toMatch('/<div class="pagination-ajax mt-8">\s*<\/div>\s*$/')
        ->and($this->get(route('users.index'), lstXhr())->getContent())->toMatch('/<div class="pagination-ajax mt-8">\s*<\/div>\s*$/')
        ->and($this->get(route('uc-testimonies.admin'), lstXhr())->getContent())->toMatch('/<div class="pagination-ajax mt-8 w-full">\s*<\/div>\s*$/')
        ->and($this->get(route('businesses.admin'), lstXhr())->getContent())->not->toContain('pagination-ajax');
});

// --- Rows and buttons the admin scripts read ---

test('the admin business ajax partial leaves the counters out, so a type switch keeps the first counters on screen', function () {
    $admin = User::factory()->admin()->create();
    Business::factory()->approved()->featured()->create(['name' => 'Featured Biz']);

    $full = $this->actingAs($admin)->get(route('businesses.admin'))->getContent();
    $partial = $this->actingAs($admin)->get(route('businesses.admin', ['type' => 'intrapreneur']), lstXhr())->getContent();

    expect($full)->toContain('<span class="featured-count font-semibold">1</span>')
        ->and($partial)->not->toContain('featured-count')
        ->and($partial)->not->toContain('card !p-4');
});

test('only the business rows carry the featured form class the admin script intercepts', function () {
    $admin = User::factory()->admin()->create();
    $business = Business::factory()->approved()->create();
    Company::factory()->approved()->create();

    $businesses = $this->actingAs($admin)->get(route('businesses.admin'), lstXhr())->getContent();
    $profiles = $this->actingAs($admin)->get(route('businesses.admin', ['type' => 'intrapreneur']), lstXhr())->getContent();

    expect($businesses)->toContain('<form action="'.route('businesses.toggle-featured', $business).'" method="POST" class="toggle-featured-form">')
        ->and(substr_count($businesses, 'class="toggle-featured-form"'))->toBe(1)
        ->and($profiles)->not->toContain('toggle-featured-form');
});

test('the testimony partial keeps its standalone featured button and relative toggle URL', function () {
    $user = User::factory()->create(['testimony' => 'Example', 'is_visible' => false]);
    $html = $this->actingAs(User::factory()->admin()->create())->get(route('uc-testimonies.admin'), lstXhr())->getContent();

    expect($html)->toContain('<button type="button" data-featured-button')
        ->toContain('data-testimony-featured-toggle="'.route('uc-testimonies.toggle-featured', $user, false).'"')
        ->toContain('data-user-id="'.$user->id.'"')
        ->toContain('disabled')
        ->not->toContain('<form');
});

test('the testimony admin page carries the counter ids its script updates', function () {
    $html = $this->actingAs(User::factory()->admin()->create())->get(route('uc-testimonies.admin'))->getContent();

    expect(substr_count($html, 'id="stat-total-testimonies"'))->toBe(1)
        ->and(substr_count($html, 'id="stat-featured-testimonies"'))->toBe(1)
        ->and($this->get(route('uc-testimonies.admin'), lstXhr())->getContent())->not->toContain('stat-featured-testimonies');
});

test('the admin business page holds the status modal the rows open', function () {
    $html = $this->actingAs(User::factory()->admin()->create())->get(route('businesses.admin'))->getContent();

    expect($html)
        ->toContain('x-show="showStatusModal" x-cloak role="dialog" aria-modal="true"')
        ->toContain('id="statusModal"')
        ->toContain('aria-labelledby="modal-title"')
        ->toContain('<form id="statusForm" :action="review.url" method="POST" class="modal-panel space-y-5">')
        ->toContain('id="businessNameDisplay"')
        ->toContain('<select name="status" id="statusSelect" x-model="review.status" class="field-input">')
        ->toContain('id="reasonField" x-show="'.Js::from(Business::APPROVAL_STATUSES_WITH_REASON).'.includes(review.status)"')
        ->toContain('<textarea name="rejection_reason" id="rejection_reason" x-model="review.reason"')
        ->and(substr_count($html, '@click="showStatusModal = false"'))->toBe(2)
        ->and(preg_match_all('/<option value="(\w+)">([^<]+)<\/option>/', substr($html, strpos($html, 'id="statusSelect"'), 600), $options))->toBe(4)
        ->and(array_combine($options[1], $options[2]))->toBe([
            'pending' => 'Pending approval',
            'approved' => 'Approved',
            'need_revision' => 'Needs revision',
            'rejected' => 'Rejected',
        ]);
});

test('each list partial shows its own empty state', function () {
    withSqliteRegexp();
    $this->actingAs(User::factory()->admin()->create());

    expect($this->get(route('businesses.index'), lstXhr())->getContent())->toContain('Nothing matches your search')->toContain('Try a different name, or clear the filters.')
        ->and($this->get(route('businesses.admin'), lstXhr())->getContent())->toContain('No businesses match your search.')
        ->and($this->get(route('businesses.admin', ['type' => 'intrapreneur']), lstXhr())->getContent())->toContain('No work profiles match your search.')
        ->and($this->get(route('uc-testimonies.admin'), lstXhr())->getContent())->toContain('No testimonies found')->toContain('Try a different search.')
        ->and($this->get(route('users.index', ['search' => 'zzz']), lstXhr())->getContent())->toContain('<button type="button" @click="resetFilters()" class="btn btn-secondary mt-4">Clear filters</button>');
});

// --- Import manager ---

test('both admin lists that import include the import manager with its relative endpoints and their own dialog ids', function () {
    withSqliteRegexp();
    $this->actingAs(User::factory()->admin()->create());
    $manager = '<div x-data="sharedImportManager()" data-check-url="/import-progress/check" data-progress-url="/import-progress/__ID__" data-clear-url="/clear-active-import" @start-import.window="uploadImportFile($event.detail)" class="relative">';

    $users = $this->get(route('users.index'))->getContent();
    $businesses = $this->get(route('businesses.admin'))->getContent();

    expect(substr_count($users, $manager))->toBe(1)
        ->and(substr_count($businesses, $manager))->toBe(1)
        ->and($users)->toContain('<form action="'.route('users.import').'" method="POST" enctype="multipart/form-data" @submit.prevent="$dispatch(\'start-import\', $el)" class="mt-5 space-y-5">')
        ->toContain('x-data="importDropzone(\'csv_file\', \'file_name\')"')
        ->toContain('<input type="file" name="file" required class="sr-only" id="csv_file" @change="showChosenFile">')
        ->and($businesses)->toContain('<form action="'.route('businesses.import').'" method="POST" enctype="multipart/form-data"')
        ->toContain('x-data="importDropzone(\'biz_csv_file\', \'biz_file_name\')"')
        ->and($this->get(route('uc-testimonies.admin'))->getContent())->not->toContain('sharedImportManager')
        ->and($this->get(route('users.index'), lstXhr())->getContent())->not->toContain('sharedImportManager');
});

// --- Session messages in the app layout ---

test('the app layout shows each session message as its own toast in a fixed order, escaped, and skips info', function (bool $signedIn) {
    if ($signedIn) {
        $this->actingAs(User::factory()->create());
    }

    $html = $this->withSession(['warning' => 'Warn text', 'info' => 'Info key text', 'status' => 'Status text', 'error' => 'Error text', 'success' => 'Saved <b>ok</b>'])
        ->get(route('about'))->assertOk()->getContent();

    $toast = fn (string $class, string $icon, string $text) => '/'.preg_quote('<div x-data="autoHide(5000)" x-show="show" x-transition.opacity.duration.150ms class="toast '.$class.'" role="status">', '/')
        .'\s*'.preg_quote('<i class="bi '.$icon.' mt-0.5 text-lg" aria-hidden="true"></i>', '/')
        .'\s*'.preg_quote('<p class="flex-1 text-base text-gray-900">'.$text.'</p>', '/').'/';

    $positions = array_map(fn ($pattern) => preg_match($pattern, $html, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : false, [
        $toast('toast-success', 'bi-check-circle-fill text-green-700', 'Saved &lt;b&gt;ok&lt;/b&gt;'),
        $toast('toast-error', 'bi-exclamation-triangle-fill text-red-700', 'Error text'),
        $toast('toast-info', 'bi-info-circle-fill text-brand-600', 'Status text'),
        $toast('toast-warning', 'bi-exclamation-circle-fill text-amber-600', 'Warn text'),
        '/'.preg_quote('<div x-data="toastStack" @notify.window="add($event)" class="flex flex-col gap-3">', '/').'/',
    ]);

    expect($positions)->each->toBeInt()
        ->and($positions)->toBe(collect($positions)->sort()->values()->all())
        ->and($html)->not->toContain('Info key text')
        ->and($html)->not->toContain('guestToasts')
        ->and(substr_count($html, 'x-data="toastStack"'))->toBe(1)
        ->and(strpos($html, '<div class="toast-stack">'))->toBeLessThan($positions[0]);
})->with(['guest' => false, 'signed in' => true]);

test('the app layout without messages renders only the script toast stack', function () {
    $html = $this->get(route('about'))->getContent();

    expect($html)->toContain('<div class="toast-stack">')
        ->not->toContain('autoHide(5000)')
        ->not->toContain('autoHide(9000)')
        ->and(substr_count($html, 'x-data="toastStack"'))->toBe(1);
});

test('the app layout lists validation errors in one alert toast that stays nine seconds', function () {
    $html = $this->withSession(['errors' => lstErrors(['name' => ['Name is required.'], 'email' => ['Email <bad>.']])])
        ->get(route('about'))->getContent();

    expect($html)
        ->toContain('<div x-data="autoHide(9000)" x-show="show" x-transition.opacity.duration.150ms class="toast toast-error" role="alert">')
        ->toContain('<p class="text-base font-semibold text-gray-900">Please fix the following</p>')
        ->toContain('<li>Name is required.</li>')
        ->toContain('<li>Email &lt;bad&gt;.</li>')
        ->and(substr_count($html, 'role="alert"'))->toBe(1)
        ->and(strpos($html, 'autoHide(9000)'))->toBeLessThan(strpos($html, 'x-data="toastStack"'));
});

test('the login page sits in the app layout, so its messages are server toasts, not guest toasts', function () {
    $html = $this->withSession(['error' => 'Your session has ended. Please log in again.'])->get(route('login'))->assertOk()->getContent();

    expect($html)->toContain('class="toast toast-error" role="status"')
        ->toContain('Your session has ended. Please log in again.')
        ->not->toContain('guestToasts');
});

// --- Session messages in the guest layout ---

test('the guest layout hands success, error and status, then every validation error, to guestToasts and leaves warning and info out', function () {
    $html = $this->withSession([
        'warning' => 'Warn text',
        'info' => 'Info key text',
        'status' => 'Link sent',
        'error' => 'Bad link',
        'success' => 'Saved <b>ok</b>',
        'errors' => lstErrors(['email' => ['Email is required.', 'Email <is> odd.']]),
    ])->get(route('password.request'))->assertOk()->getContent();

    expect(lstJsArg($html, 'guestToasts'))->toBe([
        ['message' => 'Saved <b>ok</b>', 'type' => 'success'],
        ['message' => 'Bad link', 'type' => 'error'],
        ['message' => 'Link sent', 'type' => 'status'],
        ['message' => 'Email is required.', 'type' => 'error'],
        ['message' => 'Email <is> odd.', 'type' => 'error'],
    ])->and($html)->toContain('@notify.window="add($event)" class="toast-stack">')
        ->toContain('x-data="guestToasts(JSON.parse(\'')
        ->not->toContain('<b>ok</b>')
        ->not->toContain('Email <is> odd.')
        ->not->toContain('Warn text')
        ->not->toContain('autoHide(')
        ->not->toContain('x-data="toastStack"')
        ->and(substr_count($html, 'x-data="guestToasts('))->toBe(1);
});

test('the guest layout without messages starts guestToasts with an empty list', function () {
    expect($this->get(route('password.request'))->getContent())
        ->toContain('<div x-data="guestToasts([])" @notify.window="add($event)" class="toast-stack">');
});

test('both toast lists draw each toast from the same template keyed by type', function () {
    $guest = $this->get(route('password.request'))->getContent();
    $app = $this->get(route('about'))->getContent();
    $template = '<div class="toast" :class="{ \'toast-success\': toast.type === \'success\', \'toast-error\': toast.type === \'error\', \'toast-info\': toast.type === \'info\' || toast.type === \'status\', \'toast-warning\': toast.type === \'warning\' }" role="status">';

    expect($guest)->toContain('<template x-for="toast in toasts" :key="toast.id">')->toContain($template)->toContain('<p class="flex-1 text-base text-gray-900" x-text="toast.message"></p>')->toContain('@click="remove(toast.id)"')
        ->and($app)->toContain('<template x-for="toast in toasts" :key="toast.id">')->toContain($template)->toContain('<p class="flex-1 text-base text-gray-900" x-text="toast.message"></p>')->toContain('@click="remove(toast.id)"');
});

// --- Tom Select hooks ---

test('the forms mark their searchable selects with data-tom-select and the placeholder text', function () {
    withRegionTables();
    $user = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $placeholders = function (string $html): array {
        preg_match_all('/<select name="([^"]+)" id="[^"]+" data-tom-select="([^"]+)"( multiple)?/', $html, $m, PREG_SET_ORDER);
        expect(substr_count($html, 'data-tom-select='))->toBe(count($m));

        return array_map(fn ($row) => [$row[1], $row[2], isset($row[3])], $m);
    };

    expect($placeholders($this->actingAs($user)->get(route('businesses.create'))->getContent()))->toBe([
        ['category_id', 'Choose a category', false],
        ['business_mode', 'Choose one', false],
    ]);

    expect($placeholders($this->actingAs($admin)->get(route('businesses.create'))->getContent()))->toBe([
        ['category_id', 'Choose a category', false],
        ['business_mode', 'Choose one', false],
        ['user_id', 'Choose the main owner', false],
        ['owner_ids[]', 'Choose other owners', true],
    ]);

    expect($placeholders($this->actingAs($admin)->get(route('users.create'))->getContent()))->toBe([
        ['student_status', 'Choose a status', false],
        ['current_status', 'Choose one', false],
        ['owned_businesses[]', 'Choose businesses', true],
    ]);

    expect($placeholders($this->actingAs($user)->get(route('intrapreneurs.create'))->getContent()))->toBe([
        ['category_id', 'Choose an industry', false],
        ['level_position', 'Choose a level', false],
        ['company_scale', 'Choose a size', false],
    ]);

    expect($placeholders($this->actingAs($admin)->get(route('intrapreneurs.create'))->getContent()))->toBe([
        ['category_id', 'Choose an industry', false],
        ['level_position', 'Choose a level', false],
        ['company_scale', 'Choose a size', false],
        ['user_id', 'Choose the student', false],
    ]);
});
