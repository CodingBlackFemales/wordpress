(function (window, $, apiFetch) {
    'use strict';
    var context = window.ppElementorContext;
    if (!context) return;

    function scoped(value, method, isPath) {
        if (typeof value !== 'string' || !/^(GET|HEAD)$/i.test(method || 'GET')) return value;
        var url, root, route;
        try {
            root = new URL(context.root, window.location.href);
            url = new URL(value, window.location.href);
            if (isPath) {
                if (!/^\/elementor\/v1\/globals\/?(?:\?|$)/.test(value)) return value;
            } else {
                if (url.origin !== root.origin) return value;
                route = url.searchParams.get('rest_route');
                if (route) {
                    if (route.replace(/\/$/, '') !== '/elementor/v1/globals' || url.pathname !== root.pathname) return value;
                } else if (url.pathname.replace(/\/$/, '') !== root.pathname.replace(/\/$/, '') + '/elementor/v1/globals') {
                    return value;
                }
            }
            url.searchParams.set('_pp_elementor_post', context.post);
            url.searchParams.set('_pp_elementor_nonce', context.nonce);
            return isPath ? url.pathname + url.search : url.href;
        } catch (error) {
            return value;
        }
    }

    if (apiFetch && apiFetch.use) {
        apiFetch.use(function (options, next) {
            var copy = Object.assign({}, options);
            if (copy.path) copy.path = scoped(copy.path, copy.method, true);
            if (copy.url) copy.url = scoped(copy.url, copy.method, false);
            return next(copy);
        });
    }
    if ($ && $.ajaxPrefilter) {
        $.ajaxPrefilter(function (options) {
            options.url = scoped(options.url, options.type, false);
        });
        $(document).on('heartbeat-send.ppElementor', function (event, data) {
            data.pp_elementor_post = context.post;
        }).on('heartbeat-tick.ppElementor', function (event, data) {
            if (data.pp_elementor_nonce) context.nonce = data.pp_elementor_nonce;
        });
    }
    if (window.fetch) {
        var fetch = window.fetch;
        window.fetch = function (input, options) {
            var original = typeof input === 'string' ? input : (input && (input.url || input.href));
            var url = scoped(original, (options && options.method) || (input && input.method), false);
            if (url !== original) {
                input = typeof input === 'string' || input instanceof URL ? url : new Request(url, input);
            }
            return fetch.call(this, input, options);
        };
    }
})(window, window.jQuery, window.wp && window.wp.apiFetch);
