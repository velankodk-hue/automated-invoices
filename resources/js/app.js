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

// Unsaved changes: a form is dirty when a wire:model inside it differs from the server's copy.
// Livewire keeps both on the component (canonical = last server state, reactive = what the user typed).
function valueAt(data, path) {
    return path.split('.').reduce((value, key) => (value == null ? undefined : value[key]), data);
}

function formIsDirty(form) {
    const root = form.closest('[wire\\:id]');
    const component = root && window.Livewire?.all().find((candidate) => candidate.id === root.getAttribute('wire:id'));

    if (!component) {
        return false;
    }

    const properties = [...form.querySelectorAll('*')].flatMap((element) =>
        [...element.attributes].filter((attribute) => attribute.name.startsWith('wire:model')).map((attribute) => attribute.value),
    );

    return properties.some(
        (property) => JSON.stringify(valueAt(component.canonical, property)) !== JSON.stringify(valueAt(component.reactive, property)),
    );
}

function hasUnsavedChanges() {
    return [...document.querySelectorAll('form[wire\\:submit]:not([data-unsaved-guard="off"])')].some(formIsDirty);
}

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

    if (heading) {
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
