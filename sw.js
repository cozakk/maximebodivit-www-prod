/* Service worker du site (application installable / PWA).
   - pages : reseau d'abord, sinon la derniere version gardee (le site s'ouvre hors ligne) ;
   - contenus des pages (api/content/public.php) : version gardee tout de suite, mise a jour en arriere-plan ;
   - code et styles (assets/, fichiers avec empreinte) : gardes une fois pour toutes ;
   - photos : gardees au fur et a mesure (limite de place), affichees hors ligne si deja vues ;
   - jamais : sites de demonstration (/sites-demo/), admin, espace client, statistiques, formulaires (POST), videos. */

const VERSION = 'mb-2026-12-23'
const SHELL_CACHE = `${VERSION}-shell`
const STATIC_CACHE = `${VERSION}-static`
const CONTENT_CACHE = `${VERSION}-content`
const IMAGE_CACHE = `${VERSION}-images`
const MAX_IMAGES = 250
const MAX_CONTENT = 60

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches
      .open(SHELL_CACHE)
      .then((cache) => cache.addAll(['/', '/manifest.webmanifest', '/pwa/icon-192.png']))
      .then(() => self.skipWaiting())
  )
})

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) => Promise.all(keys.filter((key) => key.startsWith('mb-') && !key.startsWith(VERSION)).map((key) => caches.delete(key))))
      .then(() => self.clients.claim())
  )
})

const trim = async (cacheName, max) => {
  const cache = await caches.open(cacheName)
  const keys = await cache.keys()
  if (keys.length > max) await Promise.all(keys.slice(0, keys.length - max).map((key) => cache.delete(key)))
}

const isPrivate = (url) =>
  url.pathname.startsWith('/sites-demo/') ||
  url.pathname.startsWith('/admin') ||
  url.pathname.startsWith('/espace-client') ||
  url.pathname.startsWith('/en/client-area') ||
  /^\/api\/(admin|auth|client|stats|contact)\//.test(url.pathname) ||
  /^\/api\/(track|event|vitals)\.php$/.test(url.pathname)

// Page HTML : reseau, sinon copie gardee de cette page (pages pre-rendues : HTML propre a chaque adresse),
// sinon l'accueil (l'application efface ce HTML et affiche la page demandee avec le contenu garde)
const handleNavigation = async (request) => {
  const cache = await caches.open(SHELL_CACHE)
  const key = new URL(request.url).pathname
  try {
    const response = await fetch(request)
    if (response.ok) {
      cache.put(key, response.clone())
      trim(SHELL_CACHE, 80)
    }
    return response
  } catch {
    return (await cache.match(key)) || (await cache.match('/')) || Response.error()
  }
}

const cacheFirst = async (request, cacheName, max) => {
  const cache = await caches.open(cacheName)
  const cached = await cache.match(request)
  if (cached) return cached
  try {
    const response = await fetch(request)
    if (response.ok || response.type === 'opaque') {
      cache.put(request, response.clone())
      if (max) trim(cacheName, max)
    }
    return response
  } catch {
    return cached || Response.error()
  }
}

const staleWhileRevalidate = async (request, cacheName, max) => {
  const cache = await caches.open(cacheName)
  const cached = await cache.match(request)
  const network = fetch(request)
    .then((response) => {
      if (response.ok) {
        cache.put(request, response.clone())
        trim(cacheName, max)
      }
      return response
    })
    .catch(() => cached)
  return cached || network
}

self.addEventListener('fetch', (event) => {
  const { request } = event
  if (request.method !== 'GET') return
  const url = new URL(request.url)
  // Polices Google : gardees pour un affichage identique hors ligne
  if (url.origin === 'https://fonts.googleapis.com' || url.origin === 'https://fonts.gstatic.com') {
    event.respondWith(cacheFirst(request, STATIC_CACHE))
    return
  }
  if (url.origin !== self.location.origin) return
  if (isPrivate(url)) return
  // Videos (lecture par morceaux) et apercus de brouillon : toujours le reseau
  if (request.headers.has('range') || url.pathname.startsWith('/videos/') || url.searchParams.has('apercu')) return

  if (request.mode === 'navigate') {
    event.respondWith(handleNavigation(request))
    return
  }
  if (url.pathname === '/api/content/public.php') {
    event.respondWith(staleWhileRevalidate(request, CONTENT_CACHE, MAX_CONTENT))
    return
  }
  if (url.pathname.startsWith('/assets/')) {
    event.respondWith(cacheFirst(request, STATIC_CACHE))
    return
  }
  if (request.destination === 'image' || url.pathname.startsWith('/media-web/') || url.pathname.startsWith('/media/')) {
    event.respondWith(cacheFirst(request, IMAGE_CACHE, MAX_IMAGES))
    return
  }
  if (request.destination === 'font' || request.destination === 'style' || request.destination === 'script') {
    event.respondWith(cacheFirst(request, STATIC_CACHE))
  }
})

// Mise a jour demandee par la page (nouvelle version du site)
self.addEventListener('message', (event) => {
  if (event.data === 'skipWaiting') self.skipWaiting()
})
