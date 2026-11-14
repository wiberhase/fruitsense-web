// Guarda la interfaz para que abra rápido; los datos siempre se piden al servidor.
const CACHE = 'fruitsense-v1';
const ARCHIVOS = ['./', 'index.html', 'estilos.css', 'app.js', 'icono.svg', 'manifest.json'];

self.addEventListener('install', (e) => e.waitUntil(caches.open(CACHE).then((c) => c.addAll(ARCHIVOS))));
self.addEventListener('activate', (e) => e.waitUntil(
  caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k))))));
self.addEventListener('fetch', (e) => {
  if (e.request.url.includes('/api/')) return;  // datos en vivo: sin caché
  e.respondWith(fetch(e.request).then((r) => {
    const copia = r.clone();
    caches.open(CACHE).then((c) => c.put(e.request, copia));
    return r;
  }).catch(() => caches.match(e.request)));
});
