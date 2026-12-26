/**
 * Saint Porphyrius - Native Web Push (client)
 *
 * Subscribes this browser with the site's own VAPID key through the app's
 * service worker (/sw.js) and stores the subscription on the server.
 * No third-party SDK.
 */
(function ($) {
    'use strict';

    var config = window.spPushConfig || {};

    var KEY_SYNCED = 'sp_push_synced';          // "<userId>|<endpoint>|<timestamp>"
    var KEY_OPTED_OUT = 'sp_push_opted_out';    // member switched notifications off here
    var KEY_DISMISSED = 'sp_push_prompt_dismissed';
    var RESYNC_AFTER = 24 * 60 * 60 * 1000;
    var BONUS_RETRY_AFTER = 60 * 60 * 1000;

    var SPPush = {
        registration: null,
        busy: false,

        /* ------------------------------------------------------------ support */

        isSupported: function () {
            return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
        },

        isIOS: function () {
            return /iphone|ipad|ipod/i.test(navigator.userAgent) ||
                (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        },

        isStandalone: function () {
            return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) ||
                window.navigator.standalone === true;
        },

        /** On iPhone/iPad, web push only exists inside the installed home-screen app. */
        needsInstallFirst: function () {
            return this.isIOS() && !this.isStandalone();
        },

        store: function (key, value) {
            try {
                if (value === undefined) { return window.localStorage.getItem(key); }
                if (value === null) { window.localStorage.removeItem(key); } else { window.localStorage.setItem(key, value); }
            } catch (e) { /* private mode */ }
            return null;
        },

        /* --------------------------------------------------------------- init */

        init: function () {
            var self = this;

            if (!config.vapidPublicKey || !config.userId) {
                return;
            }

            this.bindProfileToggle();

            if (!this.isSupported()) {
                if (this.needsInstallFirst()) {
                    // iPhone/iPad in a Safari tab: push exists only in the installed app.
                    this.renderStatus(false, 'install');
                    this.maybeShowInstallGuide();
                } else {
                    this.renderStatus(false, 'unsupported');
                }
                return;
            }

            this.removeOneSignal();

            this.getRegistration().then(function (registration) {
                self.registration = registration;
                return registration.pushManager.getSubscription();
            }).then(function (subscription) {
                var permission = Notification.permission;
                var optedOut = self.store(KEY_OPTED_OUT) === '1';

                if (permission === 'denied') {
                    self.renderStatus(false, 'denied');
                    return;
                }

                if (permission === 'granted' && !optedOut) {
                    // Permission was already given (most members gave it to the old
                    // system): subscribe quietly, no prompt needed.
                    return self.ensureSubscribed(subscription).then(function (sub) {
                        self.renderStatus(!!sub);
                        if (sub) { return self.syncIfNeeded(sub); }
                    });
                }

                self.renderStatus(false);

                if (permission === 'default' && !optedOut) {
                    self.maybeShowPrompt();
                }
            }).catch(function (error) {
                if (window.console) { console.warn('SP Push: init failed', error); }
                self.renderStatus(false);
            });
        },

        /**
         * The old OneSignal worker lived at scope "/" with its own subscription.
         * Remove it, so the device is not left with a subscription nobody sends to.
         */
        removeOneSignal: function () {
            try {
                navigator.serviceWorker.getRegistrations().then(function (registrations) {
                    registrations.forEach(function (registration) {
                        var worker = registration.active || registration.waiting || registration.installing;
                        if (worker && /OneSignalSDK/i.test(worker.scriptURL)) {
                            registration.unregister();
                        }
                    });
                });
                if (window.indexedDB) {
                    window.indexedDB.deleteDatabase('ONE_SIGNAL_SDK_DB');
                }
                Object.keys(window.localStorage).forEach(function (key) {
                    if (/^onesignal/i.test(key)) { window.localStorage.removeItem(key); }
                });
            } catch (e) { /* best effort */ }
        },

        getRegistration: function () {
            return navigator.serviceWorker.register(config.swUrl, { scope: config.swScope || '/app/' })
                .then(function (registration) {
                    if (registration.active) { return registration; }

                    // First visit: wait for the worker to finish activating.
                    return new Promise(function (resolve) {
                        var worker = registration.installing || registration.waiting;
                        if (!worker) { resolve(registration); return; }
                        var timer = setTimeout(function () { resolve(registration); }, 10000);
                        worker.addEventListener('statechange', function () {
                            if (worker.state === 'activated') { clearTimeout(timer); resolve(registration); }
                        });
                    });
                });
        },

        /* ---------------------------------------------------------- subscribe */

        keyBytes: function () {
            var base64 = config.vapidPublicKey.replace(/-/g, '+').replace(/_/g, '/');
            while (base64.length % 4) { base64 += '='; }
            var raw = window.atob(base64);
            var bytes = new Uint8Array(raw.length);
            for (var i = 0; i < raw.length; i++) { bytes[i] = raw.charCodeAt(i); }
            return bytes;
        },

        /** Is this subscription bound to our current key? */
        usesOurKey: function (subscription) {
            try {
                var current = subscription.options && subscription.options.applicationServerKey;
                if (!current) { return true; } // browser does not expose it; assume yes
                var a = new Uint8Array(current);
                var b = this.keyBytes();
                if (a.length !== b.length) { return false; }
                for (var i = 0; i < a.length; i++) { if (a[i] !== b[i]) { return false; } }
                return true;
            } catch (e) {
                return true;
            }
        },

        subscribeNow: function () {
            return this.registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: this.keyBytes()
            });
        },

        ensureSubscribed: function (existing) {
            var self = this;

            if (existing && this.usesOurKey(existing)) {
                return Promise.resolve(existing);
            }

            var start = existing ? existing.unsubscribe().catch(function () {}) : Promise.resolve();

            return start.then(function () {
                return self.subscribeNow();
            }).catch(function (error) {
                // A leftover subscription made with another key blocks a new one.
                return self.registration.pushManager.getSubscription().then(function (stale) {
                    if (!stale) { throw error; }
                    return stale.unsubscribe().then(function () { return self.subscribeNow(); });
                });
            });
        },

        deviceInfo: function () {
            var ua = navigator.userAgent;
            var device = this.isIOS() ? 'ios' : (/android/i.test(ua) ? 'android' : 'desktop');
            var browser = 'Other';
            if (/edg\//i.test(ua)) { browser = 'Edge'; }
            else if (/samsungbrowser/i.test(ua)) { browser = 'Samsung'; }
            else if (/opr\/|opera/i.test(ua)) { browser = 'Opera'; }
            else if (/firefox|fxios/i.test(ua)) { browser = 'Firefox'; }
            else if (/chrome|crios/i.test(ua)) { browser = 'Chrome'; }
            else if (/safari/i.test(ua)) { browser = 'Safari'; }
            return { device: device, browser: browser };
        },

        syncIfNeeded: function (subscription) {
            var last = (this.store(KEY_SYNCED) || '').split('|');
            var sameTarget = last.length === 3 && last[0] === String(config.userId) && last[1] === subscription.endpoint;
            var age = sameTarget ? Date.now() - parseInt(last[2], 10) : Infinity;
            var bonusDue = parseInt(config.subscriptionPoints, 10) > 0;

            if (sameTarget && age < (bonusDue ? BONUS_RETRY_AFTER : RESYNC_AFTER)) {
                return Promise.resolve(null);
            }
            return this.sync(subscription);
        },

        /** Tell the server about this subscription. Resolves with the server's answer. */
        sync: function (subscription) {
            var self = this;
            var json = subscription.toJSON ? subscription.toJSON() : {};
            var keys = json.keys || {};
            var info = this.deviceInfo();

            return new Promise(function (resolve, reject) {
                $.post(config.ajaxUrl, {
                    action: 'sp_push_subscribe',
                    nonce: config.nonce,
                    endpoint: subscription.endpoint,
                    p256dh: keys.p256dh || '',
                    auth: keys.auth || '',
                    device_type: info.device,
                    browser: info.browser
                }).done(function (response) {
                    if (!response || !response.success) {
                        reject(new Error(response && response.data ? response.data.message : 'sync failed'));
                        return;
                    }
                    self.store(KEY_SYNCED, [config.userId, subscription.endpoint, Date.now()].join('|'));
                    var points = parseInt(response.data.points_awarded, 10);
                    if (points > 0) {
                        config.subscriptionPoints = 0;
                        self.showPointsToast(points);
                        $('#sp-push-points-hint').remove();
                    }
                    resolve(response.data);
                }).fail(function () {
                    reject(new Error('network'));
                });
            });
        },

        /** Full flow from a tap: ask permission, subscribe, store. */
        enable: function () {
            var self = this;

            if (this.busy) { return Promise.resolve(false); }

            if (!this.isSupported()) {
                this.showMessage(this.needsInstallFirst() ? 'install' : 'unsupported');
                return Promise.resolve(false);
            }

            this.busy = true;
            this.store(KEY_OPTED_OUT, null);

            // Asked first, synchronously inside the tap: Safari (iPhone/iPad) refuses a
            // permission request that comes after any waiting, even a resolved promise.
            var asked = this.askPermission();
            var ready = this.registration ? Promise.resolve(this.registration) : this.getRegistration();

            return ready.then(function (registration) {
                self.registration = registration;
                return asked;
            }).then(function (permission) {
                if (permission !== 'granted') {
                    self.renderStatus(false, permission === 'denied' ? 'denied' : undefined);
                    if (permission === 'denied') { self.showMessage('denied'); }
                    return false;
                }
                return self.registration.pushManager.getSubscription().then(function (existing) {
                    return self.ensureSubscribed(existing);
                }).then(function (subscription) {
                    return self.sync(subscription).then(function () {
                        self.renderStatus(true);
                        return true;
                    });
                });
            }).catch(function (error) {
                if (window.console) { console.warn('SP Push: enable failed', error); }
                self.renderStatus(false);
                self.showMessage('failed');
                return false;
            }).then(function (result) {
                self.busy = false;
                return result;
            });
        },

        /** Works with both the promise form and Safari's older callback form. */
        askPermission: function () {
            return new Promise(function (resolve) {
                var done = false;
                var finish = function (value) {
                    if (done) { return; }
                    done = true;
                    resolve(value || Notification.permission);
                };
                try {
                    var result = Notification.requestPermission(finish);
                    if (result && typeof result.then === 'function') {
                        result.then(finish, function () { finish(Notification.permission); });
                    }
                } catch (e) {
                    finish(Notification.permission);
                }
            });
        },

        disable: function () {
            var self = this;

            if (this.busy || !this.registration) { return Promise.resolve(false); }
            this.busy = true;

            return this.registration.pushManager.getSubscription().then(function (subscription) {
                self.store(KEY_OPTED_OUT, '1');
                self.store(KEY_SYNCED, null);
                if (!subscription) { return; }

                $.post(config.ajaxUrl, {
                    action: 'sp_push_unsubscribe',
                    nonce: config.nonce,
                    endpoint: subscription.endpoint
                });
                return subscription.unsubscribe();
            }).catch(function () {}).then(function () {
                self.busy = false;
                self.renderStatus(false);
                return true;
            });
        },

        /* ----------------------------------------------------------------- UI */

        maybeShowPrompt: function () {
            var self = this;
            var dismissed = parseInt(this.store(KEY_DISMISSED) || '0', 10);

            if (dismissed && (Date.now() - dismissed) < 72 * 60 * 60 * 1000) {
                return;
            }

            setTimeout(function () {
                if (Notification.permission !== 'default' || document.getElementById('sp-push-prompt')) {
                    return;
                }
                self.showPrompt();
            }, (parseInt(config.promptDelay, 10) || 10) * 1000);
        },

        /**
         * iPhone/iPad opened in Safari: explain the one extra step Apple requires,
         * and what the member gets for it.
         */
        maybeShowInstallGuide: function () {
            var self = this;
            var dismissed = parseInt(this.store(KEY_DISMISSED) || '0', 10);

            if ((dismissed && (Date.now() - dismissed) < 72 * 60 * 60 * 1000) || document.querySelector('.sp-pwa-banner')) {
                return;
            }

            setTimeout(function () {
                // The app's own "add to Home Screen" banner covers the same ground.
                if (document.getElementById('sp-push-prompt') || document.querySelector('.sp-pwa-banner')) {
                    return;
                }

                var points = parseInt(config.subscriptionPoints, 10) || 0;
                var $prompt = $('<div id="sp-push-prompt" class="sp-push-prompt" role="dialog" aria-live="polite"></div>');
                var $card = $('<div class="sp-push-prompt-card"></div>').appendTo($prompt);

                $('<div class="sp-push-prompt-icon">📲</div>').appendTo($card);
                $('<h3></h3>').text('فعّل الإشعارات على الآيفون').appendTo($card);
                $('<p></p>').text('١) اضغط زر المشاركة في Safari  ٢) اختر "إضافة إلى الشاشة الرئيسية"  ٣) افتح التطبيق من الأيقونة وفعّل الإشعارات').appendTo($card);
                if (points > 0) {
                    $('<div class="sp-push-prompt-points"></div>').text('🎁 هتاخد ' + points + ' نقطة هدية عند التفعيل!').appendTo($card);
                }
                var $actions = $('<div class="sp-push-prompt-actions"></div>').appendTo($card);
                $('<button type="button" class="sp-push-prompt-accept"></button>').text('تمام').appendTo($actions)
                    .on('click', function () {
                        $prompt.remove();
                        self.store(KEY_DISMISSED, String(Date.now()));
                    });

                $('body').append($prompt);
            }, ((parseInt(config.promptDelay, 10) || 10) + 6) * 1000);
        },

        showPrompt: function () {
            var self = this;
            var points = parseInt(config.subscriptionPoints, 10) || 0;

            var $prompt = $('<div id="sp-push-prompt" class="sp-push-prompt" role="dialog" aria-live="polite"></div>');
            var $card = $('<div class="sp-push-prompt-card"></div>').appendTo($prompt);

            $('<div class="sp-push-prompt-icon">🔔</div>').appendTo($card);
            $('<h3></h3>').text(config.promptMessage || 'فعّل الإشعارات!').appendTo($card);
            $('<p></p>').text('توصلك أخبار الفعاليات والاختبارات والنقاط والمزيد').appendTo($card);
            if (points > 0) {
                $('<div class="sp-push-prompt-points"></div>').text('🎁 هتاخد ' + points + ' نقطة هدية عند التفعيل!').appendTo($card);
            }

            var $actions = $('<div class="sp-push-prompt-actions"></div>').appendTo($card);
            $('<button type="button" class="sp-push-prompt-accept"></button>').text('تفعيل الإشعارات 🔔').appendTo($actions)
                .on('click', function () {
                    $prompt.remove();
                    self.enable();
                });
            $('<button type="button" class="sp-push-prompt-later"></button>').text('لاحقاً').appendTo($actions)
                .on('click', function () {
                    $prompt.remove();
                    self.store(KEY_DISMISSED, String(Date.now()));
                });

            $('body').append($prompt);
        },

        showPointsToast: function (points) {
            var $toast = $('<div class="sp-push-toast" role="status"></div>')
                .text('🎁 +' + points + ' نقطة هدية تفعيل الإشعارات!');

            $('body').append($toast);

            setTimeout(function () {
                $toast.fadeOut(500, function () { $toast.remove(); });
            }, 4500);
        },

        messages: {
            install: 'على الآيفون أو الآيباد (iOS 16.4 أو أحدث): افتح الموقع من Safari، اضغط زر المشاركة، ثم "إضافة إلى الشاشة الرئيسية"، وافتح التطبيق من الأيقونة وفعّل الإشعارات من هنا.',
            unsupported: 'المتصفح ده مش بيدعم الإشعارات. جرّب Chrome أو ثبّت التطبيق على الموبايل.',
            denied: 'الإشعارات محظورة من إعدادات المتصفح. افتح إعدادات الموقع واسمح بالإشعارات، وبعدين حاول تاني.',
            failed: 'تعذّر تفعيل الإشعارات. تأكد من الاتصال وحاول مرة تانية.'
        },

        showMessage: function (type) {
            var $note = $('#sp-push-note');
            if ($note.length) {
                $note.text(this.messages[type] || '').show();
            } else if (this.messages[type]) {
                window.alert(this.messages[type]);
            }
        },

        /** Profile page: reflect THIS device's real state, not "some device of this member". */
        renderStatus: function (subscribed, reason) {
            var $btn = $('#sp-push-toggle-btn');
            var $status = $('#sp-push-status');

            if (!$btn.length) { return; }

            $btn.prop('disabled', false).data('subscribed', subscribed ? 1 : 0);

            if (subscribed) {
                $btn.removeClass('sp-btn-primary').addClass('sp-btn-outline').text('🔔 الإشعارات مفعّلة — إيقاف');
                $status.text('مفعّلة على هذا الجهاز ✅');
                $('#sp-push-note').hide();
                $('#sp-push-test-btn').show();
            } else {
                $btn.removeClass('sp-btn-outline').addClass('sp-btn-primary').text('🔕 تفعيل الإشعارات');
                $status.text('غير مفعّلة على هذا الجهاز');
                $('#sp-push-test-btn').hide();
                if (reason && this.messages[reason]) {
                    $('#sp-push-note').text(this.messages[reason]).show();
                }
            }
        },

        bindProfileToggle: function () {
            var self = this;

            $(document).on('click', '#sp-push-toggle-btn', function () {
                var $btn = $(this);
                if (self.busy) { return; }

                $btn.prop('disabled', true);

                var action = $btn.data('subscribed') ? self.disable() : self.enable();
                action.then(function () { $btn.prop('disabled', false); });
            });

            $(document).on('click', '#sp-push-test-btn', function () {
                var $btn = $(this);
                var label = $btn.text();

                $btn.prop('disabled', true).text('...');
                $.post(config.ajaxUrl, { action: 'sp_push_test_self', nonce: config.nonce })
                    .always(function (response) {
                        var message = response && response.data && response.data.message ? response.data.message : 'تعذّر الإرسال';
                        $('#sp-push-note').text(message).show();
                        $btn.prop('disabled', false).text(label);
                    });
            });
        }
    };

    $(function () {
        SPPush.init();
    });

    window.SPPush = SPPush;

})(jQuery);
