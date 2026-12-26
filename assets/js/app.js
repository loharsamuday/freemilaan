'use strict';

const menuButton = document.querySelector('.menu-toggle');
const navigation = document.querySelector('#primary-nav');
const navBackdrop = document.querySelector('.nav-backdrop');
const accountToggle = document.querySelector('.nav-dropdown-toggle');
const accountMenu = document.querySelector('#account-menu');
const mobileNavQuery = window.matchMedia('(max-width: 960px)');

const closeAccountMenu = () => {
    if (!accountToggle || !accountMenu) {
        return;
    }
    accountMenu.classList.remove('open');
    accountToggle.setAttribute('aria-expanded', 'false');
};

const setMobileMenuOpen = (isOpen) => {
    if (!menuButton || !navigation) {
        return;
    }
    navigation.classList.toggle('open', isOpen);
    menuButton.setAttribute('aria-expanded', String(isOpen));
    document.body.classList.toggle('nav-open', isOpen);
    if (navBackdrop) {
        navBackdrop.hidden = !isOpen;
    }
    if (!isOpen) {
        closeAccountMenu();
    }
};

if (menuButton && navigation) {
    menuButton.addEventListener('click', () => {
        const willOpen = !navigation.classList.contains('open');
        setMobileMenuOpen(willOpen);
    });

    if (navBackdrop) {
        navBackdrop.addEventListener('click', () => setMobileMenuOpen(false));
    }

    navigation.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => {
            if (mobileNavQuery.matches) {
                setMobileMenuOpen(false);
            } else {
                closeAccountMenu();
            }
        });
    });

    mobileNavQuery.addEventListener('change', () => {
        if (!mobileNavQuery.matches) {
            setMobileMenuOpen(false);
        } else {
            closeAccountMenu();
        }
    });
}

if (accountToggle && accountMenu) {
    accountToggle.addEventListener('click', (event) => {
        event.stopPropagation();
        const willOpen = !accountMenu.classList.contains('open');
        accountMenu.classList.toggle('open', willOpen);
        accountToggle.setAttribute('aria-expanded', String(willOpen));
    });

    document.addEventListener('click', (event) => {
        if (!accountMenu.classList.contains('open')) {
            return;
        }
        if (!accountMenu.contains(event.target) && !accountToggle.contains(event.target)) {
            closeAccountMenu();
        }
    });
}

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') {
        return;
    }
    if (accountMenu && accountMenu.classList.contains('open')) {
        closeAccountMenu();
        accountToggle.focus();
    } else if (navigation && navigation.classList.contains('open')) {
        setMobileMenuOpen(false);
        menuButton.focus();
    }
});

const adminNavLinks = Array.from(document.querySelectorAll('.admin-section-nav a[href^="#"]'));
if (adminNavLinks.length > 0) {
    const adminSections = adminNavLinks
        .map((link) => document.querySelector(link.getAttribute('href')))
        .filter(Boolean);

    const setActiveAdminLink = (id) => {
        adminNavLinks.forEach((link) => {
            const matches = link.getAttribute('href') === `#${id}`;
            link.classList.toggle('is-active', matches);
            if (matches) {
                link.setAttribute('aria-current', 'location');
                const navBar = link.parentElement;
                if (navBar && navBar.scrollWidth > navBar.clientWidth) {
                    const left = link.offsetLeft - (navBar.clientWidth - link.offsetWidth) / 2;
                    navBar.scrollTo({ left: Math.max(0, left), behavior: 'smooth' });
                }
            } else {
                link.removeAttribute('aria-current');
            }
        });
    };

    if (window.location.hash) {
        const hashId = window.location.hash.slice(1);
        if (adminSections.some((section) => section.id === hashId)) {
            setActiveAdminLink(hashId);
        }
    } else if (adminSections[0]) {
        setActiveAdminLink(adminSections[0].id);
    }

    adminNavLinks.forEach((link) => {
        link.addEventListener('click', () => {
            const id = link.getAttribute('href').slice(1);
            setActiveAdminLink(id);
        });
    });

    if ('IntersectionObserver' in window && adminSections.length > 0) {
        const visible = new Map();
        const observer = new IntersectionObserver(
            (entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        visible.set(entry.target.id, entry.boundingClientRect.top);
                    } else {
                        visible.delete(entry.target.id);
                    }
                });
                if (visible.size > 0) {
                    const topMost = Array.from(visible.entries()).sort((a, b) => Math.abs(a[1] - 140) - Math.abs(b[1] - 140))[0][0];
                    setActiveAdminLink(topMost);
                }
            },
            { rootMargin: '-120px 0px -55% 0px', threshold: [0, 0.25, 0.6] }
        );
        adminSections.forEach((section) => observer.observe(section));
    }
}

const photoInput = document.querySelector('#profile-photos');
if (photoInput) {
    const allowedMimeTypes = (photoInput.accept || 'image/jpeg,image/png,image/webp')
        .split(',')
        .map((type) => type.trim())
        .filter(Boolean);
    const allowedLabel = allowedMimeTypes.includes('image/avif')
        ? 'JPEG, PNG, WebP, or AVIF'
        : 'JPEG, PNG, or WebP';
    const isAllowedPhotoFile = (file) => {
        if (file.type) {
            return allowedMimeTypes.includes(file.type);
        }
        return allowedMimeTypes.some((type) => {
            const ext = type === 'image/jpeg' ? /\.(jpe?g)$/i : new RegExp(`\\.${type.split('/')[1]}$`, 'i');
            return ext.test(file.name);
        });
    };

    photoInput.addEventListener('change', () => {
        const files = Array.from(photoInput.files || []);
        const maxCount = Number(photoInput.dataset.maxCount);
        const maxBytes = Number(photoInput.dataset.maxBytes);
        let error = '';

        if (files.length > maxCount) {
            error = `Choose no more than ${maxCount} photos at a time.`;
        } else if (files.some((file) => !isAllowedPhotoFile(file))) {
            error = `Choose ${allowedLabel} image files only.`;
        } else if (files.some((file) => file.size > maxBytes)) {
            error = `Each photo must be no larger than ${Math.floor(maxBytes / 1024 / 1024)} MB.`;
        }

        photoInput.setCustomValidity(error);
    });
}

document.querySelectorAll('input[data-digits-only]').forEach((input) => {
    const exactLength = Number(input.dataset.digitsOnly) || 10;
    const enforceDigits = () => {
        const cleaned = input.value.replace(/\D+/g, '').slice(0, exactLength);
        if (input.value !== cleaned) {
            input.value = cleaned;
        }
        if (cleaned.length > 0 && cleaned.length !== exactLength) {
            input.setCustomValidity(`Enter exactly ${exactLength} digits.`);
        } else {
            input.setCustomValidity('');
        }
    };
    input.addEventListener('input', enforceDigits);
    input.addEventListener('blur', enforceDigits);
});

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});
