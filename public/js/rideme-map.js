/*
 * RideMe map helper, shared by the website, the driver console and the admin panel.
 *
 * One small API on top of two map engines: Google Maps when a key is configured in
 * window.RIDEME.googleKey, otherwise OpenStreetMap through Leaflet (no key needed).
 *
 *   const map = await RideMap.create(element, { center: [23.78, 90.41], zoom: 12 });
 *   const pin = map.marker({ lat, lng, label: 'A', color: '#059669', popup: '<b>Start</b>', group: 'trip' });
 *   map.line([[lat, lng], [lat, lng]], { color: '#059669', group: 'trip' });
 *   map.fit([[lat, lng], ...]);  map.clearGroup('trip');  map.onClick((lat, lng) => ...);
 */
(function () {
    'use strict';

    var config = window.RIDEME || {};
    var DEFAULT_CENTER = config.center || [23.7937, 90.4066];
    var loading = null;

    function loadScript(src) {
        return new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.onload = resolve;
            script.onerror = function () { reject(new Error('Could not load ' + src)); };
            document.head.appendChild(script);
        });
    }

    function loadEngine() {
        if (loading) { return loading; }

        if (config.googleKey) {
            loading = new Promise(function (resolve, reject) {
                window.__rideMeGoogleReady = function () { resolve('google'); };
                loadScript('https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(config.googleKey) + '&callback=__rideMeGoogleReady').catch(reject);
            });
        } else {
            var css = document.createElement('link');
            css.rel = 'stylesheet';
            css.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
            css.integrity = 'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=';
            css.crossOrigin = '';
            document.head.appendChild(css);

            loading = new Promise(function (resolve, reject) {
                var script = document.createElement('script');
                script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
                script.integrity = 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=';
                script.crossOrigin = '';
                script.onload = function () { resolve('leaflet'); };
                script.onerror = function () { reject(new Error('Could not load the map')); };
                document.head.appendChild(script);
            });
        }

        return loading;
    }

    function escapeHtml(text) {
        return String(text == null ? '' : text).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function dotHtml(color, label, radius) {
        var size = radius * 2;
        return '<span style="display:flex;align-items:center;justify-content:center;width:' + size + 'px;height:' + size + 'px;border-radius:50%;'
            + 'background:' + color + ';border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.4);color:#fff;font:700 ' + Math.max(10, radius - 3) + 'px sans-serif">'
            + escapeHtml(label) + '</span>';
    }

    /** Engine-specific map wrapper. */
    function LeafletMap(element, options) {
        var map = L.map(element, { zoomControl: true }).setView(options.center || DEFAULT_CENTER, options.zoom || 12);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        }).addTo(map);

        var groups = {};
        var remember = function (group, item) { (groups[group || '_'] = groups[group || '_'] || []).push(item); };

        return {
            engine: 'leaflet',
            raw: map,
            resize: function () { map.invalidateSize(); },
            setView: function (lat, lng, zoom) { map.setView([lat, lng], zoom || map.getZoom()); },
            fit: function (points, padding) {
                if (!points.length) { return; }
                if (points.length === 1) { return map.setView(points[0], 15); }
                map.fitBounds(L.latLngBounds(points), { padding: [padding || 40, padding || 40], maxZoom: 16 });
            },
            onClick: function (callback) { map.on('click', function (e) { callback(e.latlng.lat, e.latlng.lng); }); },
            marker: function (o) {
                var radius = o.radius || 11;
                var item = L.marker([o.lat, o.lng], {
                    title: o.title || '', draggable: !!o.draggable, zIndexOffset: o.z || 0,
                    icon: L.divIcon({ className: '', html: dotHtml(o.color || '#059669', o.label || '', radius), iconSize: [radius * 2, radius * 2], iconAnchor: [radius, radius] }),
                }).addTo(map);
                if (o.popup) { item.bindPopup(o.popup); }
                if (o.onClick) { item.on('click', o.onClick); }
                if (o.onDragEnd) { item.on('dragend', function () { var p = item.getLatLng(); o.onDragEnd(p.lat, p.lng); }); }
                remember(o.group, item);
                return {
                    setPosition: function (lat, lng) { item.setLatLng([lat, lng]); },
                    remove: function () { map.removeLayer(item); },
                    openPopup: function () { item.openPopup(); },
                };
            },
            line: function (points, o) {
                o = o || {};
                var item = L.polyline(points, { color: o.color || '#059669', weight: o.weight || 4, opacity: o.opacity || 0.85, dashArray: o.dashed ? '8 8' : null }).addTo(map);
                if (o.popup) { item.bindPopup(o.popup); }
                if (o.onClick) { item.on('click', o.onClick); }
                remember(o.group, item);
                return { remove: function () { map.removeLayer(item); } };
            },
            clearGroup: function (group) {
                (groups[group || '_'] || []).forEach(function (item) { map.removeLayer(item); });
                groups[group || '_'] = [];
            },
        };
    }

    function GoogleMap(element, options) {
        var center = options.center || DEFAULT_CENTER;
        var map = new google.maps.Map(element, { center: { lat: center[0], lng: center[1] }, zoom: options.zoom || 12, mapTypeControl: false, streetViewControl: false, fullscreenControl: false });
        var info = new google.maps.InfoWindow();
        var groups = {};
        var remember = function (group, item) { (groups[group || '_'] = groups[group || '_'] || []).push(item); };

        return {
            engine: 'google',
            raw: map,
            resize: function () { google.maps.event.trigger(map, 'resize'); },
            setView: function (lat, lng, zoom) { map.setCenter({ lat: lat, lng: lng }); if (zoom) { map.setZoom(zoom); } },
            fit: function (points, padding) {
                if (!points.length) { return; }
                if (points.length === 1) { map.setCenter({ lat: points[0][0], lng: points[0][1] }); return map.setZoom(15); }
                var bounds = new google.maps.LatLngBounds();
                points.forEach(function (p) { bounds.extend({ lat: p[0], lng: p[1] }); });
                map.fitBounds(bounds, padding || 40);
            },
            onClick: function (callback) { map.addListener('click', function (e) { callback(e.latLng.lat(), e.latLng.lng()); }); },
            marker: function (o) {
                var item = new google.maps.Marker({
                    position: { lat: o.lat, lng: o.lng }, map: map, title: o.title || '', draggable: !!o.draggable, zIndex: o.z || 0,
                    label: o.label ? { text: String(o.label), color: '#ffffff', fontWeight: '700', fontSize: '12px' } : null,
                    icon: { path: google.maps.SymbolPath.CIRCLE, scale: o.radius || 11, fillColor: o.color || '#059669', fillOpacity: 1, strokeColor: '#ffffff', strokeWeight: 2 },
                });
                item.addListener('click', function () {
                    if (o.popup) { info.setContent(o.popup); info.open(map, item); }
                    if (o.onClick) { o.onClick(); }
                });
                if (o.onDragEnd) { item.addListener('dragend', function () { var p = item.getPosition(); o.onDragEnd(p.lat(), p.lng()); }); }
                remember(o.group, item);
                return {
                    setPosition: function (lat, lng) { item.setPosition({ lat: lat, lng: lng }); },
                    remove: function () { item.setMap(null); },
                    openPopup: function () { if (o.popup) { info.setContent(o.popup); info.open(map, item); } },
                };
            },
            line: function (points, o) {
                o = o || {};
                var item = new google.maps.Polyline({
                    path: points.map(function (p) { return { lat: p[0], lng: p[1] }; }), map: map,
                    strokeColor: o.color || '#059669', strokeWeight: o.weight || 4, strokeOpacity: o.dashed ? 0.55 : (o.opacity || 0.85),
                });
                item.addListener('click', function (e) {
                    if (o.popup) { info.setContent(o.popup); info.setPosition(e.latLng); info.open(map); }
                    if (o.onClick) { o.onClick(); }
                });
                remember(o.group, item);
                return { remove: function () { item.setMap(null); } };
            },
            clearGroup: function (group) {
                (groups[group || '_'] || []).forEach(function (item) { item.setMap(null); });
                groups[group || '_'] = [];
            },
        };
    }

    window.RideMap = {
        /** Open a map in an element. Resolves with the wrapper once the map engine has loaded. */
        create: function (element, options) {
            return loadEngine().then(function (engine) {
                return engine === 'google' ? GoogleMap(element, options || {}) : LeafletMap(element, options || {});
            });
        },
        /** The browser's position as [lat, lng], or rejects when it is refused or unavailable. */
        locate: function () {
            return new Promise(function (resolve, reject) {
                if (!navigator.geolocation) { return reject(new Error('Location is not available in this browser.')); }
                navigator.geolocation.getCurrentPosition(
                    function (position) { resolve([position.coords.latitude, position.coords.longitude]); },
                    function () { reject(new Error('Location permission was not given.')); },
                    { enableHighAccuracy: true, timeout: 8000, maximumAge: 15000 },
                );
            });
        },
        escape: escapeHtml,
        /** Straight-line kilometres between two points. */
        km: function (a, b) {
            var rad = Math.PI / 180;
            var dLat = (b[0] - a[0]) * rad, dLng = (b[1] - a[1]) * rad;
            var h = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a[0] * rad) * Math.cos(b[0] * rad) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
            return 6371 * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
        },
        /** "৳1,250" from paisa. */
        taka: function (paisa) {
            var value = Math.round((paisa || 0) / 100);
            return '৳' + value.toLocaleString('en-BD');
        },
    };

    /** JSON requests to the site with the CSRF token. Rejects with the first validation message. */
    window.rmHttp = function (url, method, body) {
        var token = document.querySelector('meta[name="csrf-token"]');
        return fetch(url, {
            method: method || 'GET',
            headers: Object.assign({ Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token ? token.content : '' }, body ? { 'Content-Type': 'application/json' } : {}),
            body: body ? JSON.stringify(body) : undefined,
            credentials: 'same-origin',
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (response.ok) { return data; }
                var message = data.message || 'Something went wrong.';
                if (data.errors) { message = Object.values(data.errors)[0][0]; }
                var error = new Error(message);
                error.status = response.status;
                throw error;
            });
        });
    };
})();
