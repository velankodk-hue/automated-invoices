/**
 * Glue for SPA navigation (wire:navigate).
 *
 * This module is a tracked <head> asset, so it runs once per full page load and survives every
 * page swap: each listener below is added exactly once and lives as long as the page, which is
 * why none of them is removed. Per-page behaviour hangs off livewire:navigated instead of
 * running again. Alpine components that listen globally use .window/.document modifiers or
 * clean up in destroy(), so they are removed with the page they belong to.
 */

const buildId = document.querySelector('meta[name="build-id"]')?.content;
let isFirstNavigated = true;

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    // Shared by the persisted sidebar and the top bar's menu button, which is re-rendered on every page.
    Alpine.store('nav', { open: false });

    Alpine.data('sidebar', () => {
        const desktopQuery = window.matchMedia('(min-width: 1280px)');
        let onDesktopChange = null;

        return {
            desktop: desktopQuery.matches,
            init() {
                onDesktopChange = (event) => {
                    this.desktop = event.matches;
                    if (event.matches) {
                        Alpine.store('nav').open = false;
                    }
                };
                desktopQuery.addEventListener('change', onDesktopChange);
            },
            destroy() {
                desktopQuery.removeEventListener('change', onDesktopChange);
            },
        };
    });
});

// Unsaved changes. Livewire's own "canonical" copy is the last state the server saw, not the
// last saved one (a failed submit or any other request syncs it), so each guarded form keeps
// its own baseline: taken from the server copy just before the first edit, and dropped when
// the form's wire:submit action succeeds without validation errors.
const baselines = new WeakMap();

function valueAt(data, path) {
    return path.split('.').reduce((value, key) => (value == null ? undefined : value[key]), data);
}

function submitAction(form) {
    const attribute = [...form.attributes].find((candidate) => candidate.name.startsWith('wire:submit'));

    return attribute ? attribute.value.split('(')[0].trim() : null;
}

function guardedForms() {
    return [...document.querySelectorAll('form:not([data-unsaved-guard="off"])')].filter((form) => submitAction(form) !== null);
}

function componentFor(form) {
    const root = form.closest('[wire\\:id]');

    return root ? window.Livewire?.all().find((candidate) => candidate.id === root.getAttribute('wire:id')) : undefined;
}

// Only the fields that belong to this form's component (not to a nested child component).
function modelPropertiesOf(form) {
    const root = form.closest('[wire\\:id]');

    return [...form.querySelectorAll('*')]
        .filter((element) => element.closest('[wire\\:id]') === root)
        .flatMap((element) =>
            [...element.attributes].filter((attribute) => attribute.name.startsWith('wire:model')).map((attribute) => attribute.value),
        );
}

function valuesOf(data, properties) {
    return Object.fromEntries(properties.map((property) => [property, JSON.stringify(valueAt(data, property))]));
}

function recordBaseline(event) {
    const form = event.target instanceof Element ? event.target.closest('form') : null;

    if (!form || baselines.has(form) || !guardedForms().includes(form)) {
        return;
    }

    const component = componentFor(form);

    if (component) {
        baselines.set(form, valuesOf(component.canonical, modelPropertiesOf(form)));
    }
}

// Capture phase: runs before wire:model sends anything, so the server copy is still the old value.
document.addEventListener('input', recordBaseline, true);
document.addEventListener('change', recordBaseline, true);

function formIsDirty(form) {
    const baseline = baselines.get(form);
    const component = componentFor(form);

    if (!baseline || !component) {
        return false;
    }

    const current = valuesOf(component.reactive, modelPropertiesOf(form));

    return Object.keys(current).some((property) => property in baseline && current[property] !== baseline[property]);
}

function hasUnsavedChanges() {
    return guardedForms().some(formIsDirty);
}

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('commit', ({ component, commit, succeed }) => {
        const methods = (commit.calls ?? []).map((call) => call.method);

        succeed(() => {
            // memo.errors only carries errors keyed by a component property, and many forms validate
            // under other keys (default_layout_number, current_password…). The re-rendered form shows
            // every error, though: x-ui controls get aria-invalid and x-ui.field a role="alert" line.
            if (Object.keys(component.snapshot?.memo?.errors ?? {}).length > 0) {
                return;
            }

            guardedForms()
                .filter((form) => componentFor(form) === component && methods.includes(submitAction(form)))
                .filter((form) => !form.querySelector('[aria-invalid="true"], [role="alert"]'))
                .forEach((form) => baselines.delete(form));
        });
    });
});

function unsavedChangesMessage() {
    return document.querySelector('meta[name="unsaved-changes-message"]')?.content ?? '';
}

// Back/forward has already changed the URL when this fires, so only link clicks and
// Livewire.navigate() calls are guarded; leaving the page any other way hits beforeunload.
document.addEventListener('livewire:navigate', (event) => {
    if (event.detail?.history) {
        return;
    }

    if (hasUnsavedChanges() && !window.confirm(unsavedChangesMessage())) {
        event.preventDefault();
    }
});

window.addEventListener('beforeunload', (event) => {
    if (hasUnsavedChanges()) {
        event.preventDefault();
        // Older Chromium and Safari only prompt when returnValue is set.
        event.returnValue = '';
    }
});

// Close the mobile drawer when a link inside it starts a navigation.
document.addEventListener('livewire:navigating', () => {
    const nav = window.Alpine?.store('nav');

    if (nav) {
        nav.open = false;
    }
});

function syncCurrentLinks() {
    document.querySelectorAll('[wire\\:current]').forEach((link) => {
        if (link.hasAttribute('data-current')) {
            link.setAttribute('aria-current', 'page');
        } else {
            link.removeAttribute('aria-current');
        }
    });
}

// Moves focus to the new page's heading and announces its title, as a full page load would.
function announcePage() {
    const heading = document.querySelector('main h1');

    // Livewire has already focused an [autofocus] field on the new page; leave it there.
    const active = document.activeElement;
    const autofocused = active && active !== document.body && document.querySelector('main')?.contains(active);

    if (heading && !autofocused) {
        if (!heading.hasAttribute('tabindex')) {
            heading.setAttribute('tabindex', '-1');
        }
        heading.focus({ preventScroll: true });
    }

    const announcer = document.getElementById('page-announcer');

    if (announcer) {
        announcer.textContent = '';
        window.requestAnimationFrame(() => {
            announcer.textContent = document.title;
        });
    }
}

document.addEventListener('livewire:navigated', () => {
    // Livewire also fires this once after the first full load; nothing changed then.
    if (isFirstNavigated) {
        isFirstNavigated = false;
        return;
    }

    // The redirect page (ForceFullRedirectOnNavigate) is already loading its target.
    if (document.querySelector('meta[name="navigate-redirect"]')) {
        return;
    }

    // Vite file names carry a content hash, so data-navigate-track alone can't spot a new
    // deploy; the build id in <head> (a hash of the Vite manifest) can.
    const currentBuildId = document.querySelector('meta[name="build-id"]')?.content;

    if (buildId && currentBuildId && currentBuildId !== buildId) {
        window.location.reload();
        return;
    }

    // wire:current updates data-current in its own navigated listener; run after it.
    queueMicrotask(syncCurrentLinks);
    announcePage();
    window.Livewire?.dispatch('page-changed');
});
