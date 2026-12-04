<?php

/**
 * Copyright 2010-2026 Horde LLC (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @author   Michael Slusarz <slusarz@horde.org>
 * @author   Ralf Lang <ralf.lang@ralf-lang.de>
 * @category Horde
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package  Core
 */

use Horde\Core\Factory\TokenServiceFactory;
use Horde\Core\Horde;
use Horde\Core\Session\HordeSession;
use Horde\Core\Session\HordeSessionFactory;
use Horde\Core\Session\PublishesModernSessionToAccessorTrait;
use Horde\Core\Session\SessionAccess;
use Horde\Core\Session\SessionLifecycle;
use Horde\SessionHandler\SessionHandler as ModernSessionHandler;
use Horde\SessionHandler\SessionId;
use Horde\Token\Exception\TokenException;
use Horde\Token\Token as ModernToken;

/**
 * Backwards-compatible session facade.
 *
 * Once the canonical session implementation, now a thin shim over the modern
 * PSR-4 {@see HordeSession} for legacy callers. New code should inject
 * HordeSession directly.
 *
 * Roles of the shim:
 * - Keep the legacy public API ($session->get/set/exists/remove/getToken/...)
 *   and the $GLOBALS['session'] global stable while individual call sites
 *   migrate to the modern stack.
 * - Translate legacy calls to {@see HordeSession::getScoped()} et al.
 * - Cut tokens over to the HMAC-based {@see ModernToken} service in one
 *   place so the legacy stable-randomid contract is replaced atomically.
 *
 * Wire format ownership:
 *   The modern {@see HordeSession} owns the legacy ENCRYPT/TYPE_ARRAY/TYPE_OBJECT
 *   serialization invariants. Strings get a {@see HordeSession::NOT_SERIALIZED}
 *   prefix; arrays and objects are {@see Horde_Pack}-packed; encrypted values
 *   are encrypt-of-pack. The shim no longer pre-packs or pre-prefixes; it just
 *   hands raw values to {@see HordeSession::setScoped()} /
 *   {@see HordeSession::setEncrypted()} which encode for storage.
 *
 * Treatment of $_SESSION:
 *   $_SESSION is a dumb mirror, not the source of truth. The modern
 *   HordeSession owns the data. The shim mirrors HordeSession's payload back
 *   into $_SESSION before any code path that might read $_SESSION (PHP shutdown,
 *   session_destroy()). Direct $_SESSION[...] = ... writes by callers are not
 *   supported and will be silently overwritten on the next sync.
 *
 * @author   Michael Slusarz <slusarz@horde.org>
 * @author   Ralf Lang <ralf.lang@ralf-lang.de>
 * @category Horde
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package  Core
 *
 * @property-read integer $begin             The timestamp when this session
 *                                           began (0 if unknown).
 * @property-read boolean $regenerate_due    True if session ID is due for
 *                                           regeneration (since 2.5.0).
 * @property-read integer $regenerate_interval  The regeneration interval
 *                                           (since 2.5.0).
 * @property-write array $session_data       Manually set session data (since
 *                                           2.5.0).
 */
class Horde_Session implements Horde_Shutdown_Task
{
    use PublishesModernSessionToAccessorTrait;

    /* Class constants. */
    public const BEGIN = '_b';
    public const ENCRYPTED = '_e'; /* @since 2.7.0 */
    public const MODIFIED = '_m'; /* @deprecated */
    public const PRUNE = '_p';
    public const REGENERATE = '_r'; /* @since 2.5.0 */

    public const TYPE_ARRAY = 1;
    public const TYPE_OBJECT = 2;
    public const ENCRYPT = 4; /* @since 2.7.0 */

    /**
     * Marker prefix for raw string values. Re-exported from
     * {@see HordeSession::NOT_SERIALIZED} so legacy callers that reference
     * `Horde_Session::NOT_SERIALIZED` keep working unchanged.
     */
    public const NOT_SERIALIZED = HordeSession::NOT_SERIALIZED;

    public const NONCE_ID = 'session_nonce'; /* @since 2.11.0 */
    public const TOKEN_ID = 'session_token';

    /** @deprecated Use Horde_Core_Cache_SessionObjects instead. */
    public const DATA = '_d';

    /**
     * Maximum size of the pruneable data store.
     *
     * @var integer
     */
    public $maxStore = 20;

    /**
     * BC stub for the legacy session handler. Some out-of-tree code sets
     * `$session->sessionHandler->changed = true` to flag a write; this object
     * accepts that without effect (the modern SessionHandler always persists
     * dirty sessions on shutdown).
     *
     * @var object
     */
    public object $sessionHandler;

    /**
     * The modern session-access slot. Resolved at construction time,
     * used by {@see modern()} to fetch the currently-canonical
     * {@see HordeSession} value on every read.
     *
     * Nullable to accommodate the legacy fallback path: constructors
     * that explicitly pass a HordeSession (Horde_Test_Factory_Session,
     * unit tests) bypass the accessor entirely and pin that instance
     * via {@see $explicitModern}.
     */
    private ?SessionAccess $modernAccess = null;

    /**
     * An explicitly-passed HordeSession, used only by the legacy
     * constructor form. When set, {@see modern()} returns this value
     * unconditionally instead of consulting the accessor. Preserved
     * for test/fixture compatibility.
     */
    private ?HordeSession $explicitModern = null;

    /**
     * The token service used for getToken()/checkToken(). Resolved lazily to
     * avoid a circular dependency at construction time: the legacy
     * TokenServiceFactory::create() path reads $GLOBALS['session'], which is
     * this very object, not yet assigned to the global at constructor entry.
     */
    private ?ModernToken $tokenService = null;

    /**
     * Optional explicit token service injected at construction time. When set,
     * {@see _tokenService()} returns this instead of building one from the
     * modern session.
     */
    private ?ModernToken $explicitTokenService = null;

    /**
     * Indicates that the session is active (read/write).
     */
    protected bool $_active = false;

    /**
     * Indicate that a new session ID has been generated for this page load.
     */
    protected bool $_cleansession = false;

    /**
     * Pointer to the session data. Kept for BC: some legacy code reads
     * `$session->session_data` (settable via __set) or peeks at this property
     * directly. Now points at $_SESSION, which the shim keeps mirrored from
     * the modern session.
     *
     * @var array
     */
    protected $_data;

    /**
     * Constructor.
     *
     * All dependencies are optional: when omitted they are resolved from the
     * global injector. This keeps `new Horde_Session()` callers (legacy tests,
     * Horde_Test_Factory_Session, the SESSION_NONE Registry branch) working
     * unchanged while modern callers and DI can pass explicit instances.
     */
    public function __construct(
        ?HordeSession $modern = null,
        ?ModernToken $tokenService = null
    ) {
        if ($modern !== null) {
            // Legacy path: caller passed an explicit HordeSession
            // (Horde_Test_Factory_Session, unit tests). Pin it — the
            // accessor is not consulted.
            $this->explicitModern = $modern;
        } else {
            // Modern path: resolve the request-scoped SessionAccess.
            // Every subsequent read via modern() consults the accessor
            // fresh, so post-regeneration values reach us automatically.
            // See horde/Core#190.
            $this->modernAccess = $this->_resolveAccess();
        }
        $this->explicitTokenService = $tokenService;

        /* Make sure the global session variable is initialised and points to
         * the array the shim mirrors into. */
        if (!isset($_SESSION)) {
            $_SESSION = [];
        }
        $this->_data = &$_SESSION;

        /* The legacy handler property is exposed publicly; provide a stub so
         * out-of-tree code that sets `->changed = true` keeps working. */
        $this->sessionHandler = new class {
            public bool $changed = false;
        };
    }

    /**
     * Read the currently-canonical {@see HordeSession} value.
     *
     * When constructed with an explicit HordeSession (legacy path),
     * always returns that instance. Otherwise consults the
     * {@see SessionAccess} slot fresh on every call — so a
     * {@see SessionLifecycle::regenerate()} that mints a successor
     * value reaches all the shim's subsequent reads without any
     * explicit "refresh $this->modern" step.
     *
     * When the accessor has no current session yet (before
     * {@see SessionLifecycle::start()}, after
     * {@see SessionLifecycle::destroy()}), falls back to a direct
     * container lookup and finally to constructing a minimal instance
     * — matching the pre-accessor _resolveModern behavior.
     */
    private function modern(): HordeSession
    {
        if ($this->explicitModern !== null) {
            return $this->explicitModern;
        }
        if ($this->modernAccess !== null && $this->modernAccess->hasCurrent()) {
            return $this->modernAccess->current();
        }
        return $this->_resolveModernFallback();
    }

    /**
     * Resolve the {@see SessionAccess} slot for this shim instance.
     *
     * Prefers the global injector — the same container that
     * {@see SessionLifecycle} writes fresh HordeSession values into on
     * every lifecycle transition. Legacy test contexts without an
     * injector fall through to null and the shim's fallback resolution
     * kicks in inside {@see modern()}.
     */
    private function _resolveAccess(): ?SessionAccess
    {
        if (!isset($GLOBALS['injector'])) {
            return null;
        }
        try {
            $access = $GLOBALS['injector']->get(SessionAccess::class);
            return $access instanceof SessionAccess ? $access : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Pre-accessor fallback: resolve a HordeSession directly.
     *
     * Preserves the shape of the old _resolveModern() so that legacy
     * test contexts and pre-setup bootstrap moments still get a usable
     * instance. Called only from {@see modern()} when the accessor
     * cannot provide a value.
     */
    private function _resolveModernFallback(): HordeSession
    {
        if (isset($GLOBALS['injector'])) {
            return $GLOBALS['injector']->get(HordeSession::class);
        }

        $sid = (string) (session_id() ?: 'none');
        return new HordeSession(
            new SessionId($sid !== '' ? $sid : 'none'),
            $_SESSION ?? []
        );
    }

    /**
     * Resolve the modern SessionLifecycle from the global injector.
     *
     * The shim wraps the lifecycle: setup/start/clean/destroy/regenerate/
     * close all delegate the actual PHP-session work to it. Returns null
     * for legacy/test contexts without an injector — the caller falls
     * back to inline session_*() calls in that case.
     */
    private function _resolveLifecycle(): ?SessionLifecycle
    {
        if (isset($GLOBALS['injector'])) {
            return $GLOBALS['injector']->get(SessionLifecycle::class);
        }
        return null;
    }

    /**
     */
    public function __get($name)
    {
        switch ($name) {
            case 'begin':
                // Read through to the modern session regardless of
                // `_active`. close() (used by read-only service scripts
                // such as download/view) flips `_active` to false but
                // never clears the underlying data, so the previous
                // "!$this->_active -> 0" short-circuit made `begin` (and
                // thus Registry::checkExistingAuth()'s max_time check)
                // report an unauthenticated session in every closed,
                // read-only request once `session.max_time` was
                // configured. See horde/imp#88.
                $begin = $this->modern()->getSessionBegin();
                if ($begin !== null) {
                    return $begin->getTimestamp();
                }
                $value = $this->_data[self::BEGIN] ?? 0;

                return is_int($value) ? $value : 0;

            case 'regenerate_due':
                $regen = $this->_data[self::REGENERATE] ?? null;
                return is_int($regen) && time() >= $regen;

            case 'regenerate_interval':
                // DEFAULT: 6 hours
                return 21600;
        }

        return null;
    }

    /**
     */
    public function __set($name, $value)
    {
        switch ($name) {
            case 'session_data':
                /* Used by the legacy SessionHandler factory's session-decode
                 * path (`readSessionData`) to swap in foreign session data
                 * temporarily. Replace both views. */
                $this->_data = &$value;
                $_SESSION = $value;
                $this->_rebuildModern();
                break;
        }
    }

    /**
     * Sets a custom session handler up, if there is one.
     *
     * Tunes PHP session ini settings, registers the modern PSR-4
     * {@see ModernSessionHandler} as PHP's save handler, and optionally starts
     * the session. Legacy callers in horde/base (login.php, LoginService) call
     * this after destroying a session on logout to start a fresh anonymous
     * session.
     *
     * @param boolean $start         Initiate the session?
     * @param string  $cache_limiter Override for the session cache limiter
     *                               value.
     * @param string  $session_id    The session ID to use.
     *
     * @throws Horde_Exception
     */
    public function setup(
        $start = true,
        $cache_limiter = null,
        $session_id = null
    ) {
        $lifecycle = $this->_resolveLifecycle();
        if ($lifecycle !== null) {
            // Delegate the PHP-session work (cookie params, ini tuning,
            // save handler, cookie-domain guard, optional session_start)
            // to the lifecycle. Pass start=false: the shim drives start()
            // itself so its own bookkeeping (_active, _data) stays in
            // lock-step with the rest of the shim's public surface.
            $lifecycle->setup(
                start: false,
                cacheLimiter: $cache_limiter,
                sessionId: $session_id,
            );
        } else {
            // Fallback for legacy/test contexts without an injector. The
            // shim opens the session directly; this branch matches the
            // pre-delegation behaviour bit-for-bit so existing tests that
            // bypass the injector keep working.
            global $conf;

            ini_set('url_rewriter.tags', 0);

            if (!empty($conf['cookie']['domain'])
                && (strpos($conf['server']['name'], '.') === false)) {
                throw new Horde_Exception(sprintf(
                    'Session cookies will not work because the server name "%s" '
                    . 'is a single-label hostname (no dot) but a cookie domain '
                    . '("%s") is configured. Browsers reject Domain= cookie '
                    . 'attributes on hostnames without a dot. This typically '
                    . 'affects http://localhost and other single-label hostnames. '
                    . 'Either: (1) use a fully qualified hostname like '
                    . 'http://horde.localhost or http://example.test, '
                    . '(2) clear $conf[\'cookie\'][\'domain\'] to let the browser '
                    . 'scope the cookie to the exact hostname, or '
                    . '(3) enable URL-based sessions by clearing '
                    . '$conf[\'session\'][\'use_only_cookies\'] (not recommended).',
                    (string) ($conf['server']['name'] ?? ''),
                    (string) $conf['cookie']['domain']
                ));
            }

            if (!empty($conf['session']['timeout'])) {
                ini_set('session.gc_maxlifetime', $conf['session']['timeout']);
            }

            /* Set SameSite on the session cookie.
             * This prevents CSRF vectors reliant on the browser attaching the cookie to an attacker-triggered GET.
             * Default to lax type. Admins may override via $conf['cookie']['samesite']
             * Choose 'None' for embedded/iframe deployments
             */
            session_set_cookie_params([
                'lifetime' => (int) ($conf['session']['timeout'] ?? 0),
                'path' => (string) ($conf['cookie']['path'] ?? ''),
                'domain' => (string) ($conf['cookie']['domain'] ?? ''),
                'secure' => !empty($conf['use_ssl']) && $conf['use_ssl'] == 1,
                'httponly' => true,
                'samesite' => (string) ($conf['cookie']['samesite'] ?? 'Lax'),
            ]);
            session_cache_limiter(
                is_null($cache_limiter)
                    ? (string) ($conf['session']['cache_limiter'] ?? '')
                    : $cache_limiter
            );
            session_name(urlencode((string) ($conf['session']['name'] ?? '')));
            if ($session_id) {
                session_id($session_id);
            }
        }

        /* Pin the shim's mirror to the addFinal() slot. This is the
         * legacy-stack contract: regular Horde_Shutdown_Tasks may write
         * through the shim's API; addFinal() runs last so those writes
         * land in HordeSession before this mirror copies them back to
         * $_SESSION. addFinal() is single-slot last-writer-wins. */
        if (isset($GLOBALS['injector'])) {
            $GLOBALS['injector']->get(Horde_Shutdown::class)->addFinal($this);
        }

        if ($start) {
            $this->start();
            $this->_start();
        }
    }

    /**
     * Starts the session.
     *
     * Calls session_start() and rebuilds the modern HordeSession from the now
     * populated $_SESSION so subsequent reads see the persisted data.
     */
    public function start()
    {
        $lifecycle = $this->_resolveLifecycle();
        if ($lifecycle !== null) {
            // Lifecycle does session_start(), sets its own active flag,
            // and rebuilds HordeSession over the now-populated $_SESSION.
            $lifecycle->start();
        } else {
            // Fallback for legacy/test contexts without an injector.
            ini_set('session.hash_function', 0);
            ini_set('session.hash_bits_per_character', 5);
            session_start();
        }

        $this->_active = true;
        $this->_data = &$_SESSION;
        $this->_rebuildModern();
    }

    /**
     * Tasks to perform when starting a session.
     */
    private function _start()
    {
        $curr_time = time();

        /* Create internal data arrays. */
        if ($this->modern()->getSessionBegin() === null
            && !isset($this->_data[self::BEGIN])) {
            $this->_data[self::BEGIN] = $curr_time;
            $this->_data[self::REGENERATE] = $curr_time
                + $this->regenerate_interval;
            // Begin and regenerate slots are top-level ints on the
            // modern HordeSession (matching what getSessionBegin and
            // getRegenerationDeadline read). The legacy setScoped(_,
            // '', ...) calls wrote the wrong shape ($data['_b']['']
            // and $data['_r'][''] instead of $data['_b'] / $data['_r'])
            // and broke modern readers. The typed setters keep all
            // writers aligned.
            $this->modern()->setSessionBegin($curr_time);
            $this->modern()->setRegenerationDeadline(
                $curr_time + $this->regenerate_interval
            );
        }
    }

    /**
     * Regenerate the session ID.
     *
     * @since 2.5.0
     */
    public function regenerate()
    {
        $lifecycle = $this->_resolveLifecycle();
        if ($lifecycle !== null) {
            // Lifecycle does mirror + session_regenerate_id(true) +
            // writes the new _r deadline via
            // HordeSession::setRegenerationDeadline + clears lifecycle
            // markers.
            $lifecycle->regenerate();
            $this->_data = &$_SESSION;
            $deadline = $this->modern()->getRegenerationDeadline();
            if ($deadline !== null) {
                $this->_data[self::REGENERATE] = $deadline;
            }
            return;
        }

        /* Fallback for legacy/test contexts without an injector. Mirrors
         * the pre-delegation behaviour bit-for-bit. */
        $this->_mirrorToSession();
        session_regenerate_id(true);
        $regenAt = time() + $this->regenerate_interval;
        $this->_data[self::REGENERATE] = $regenAt;
        $this->modern()->setRegenerationDeadline($regenAt);
    }

    /**
     * Destroys any existing session on login and make sure to use a new
     * session ID, to avoid session fixation issues. Should be called before
     * checking a login.
     *
     * @return boolean  True if the session was cleaned.
     */
    public function clean()
    {
        if ($this->_cleansession) {
            return false;
        }

        $lifecycle = $this->_resolveLifecycle();
        if ($lifecycle !== null) {
            // Lifecycle does session_regenerate_id, session_unset,
            // $_SESSION reset, rebuild HordeSession, initialiseTimestamps,
            // Horde_Secret_Cbc::setKey, and clears lifecycle markers.
            // It also sets its own _active flag and idempotency state.
            $lifecycle->clean();

            // Refresh the shim's bookkeeping to match the now-cleaned
            // PHP session. _data must rebind to $_SESSION because
            // session_unset() detached the previous binding.
            //
            // The modern session pointer refreshes automatically:
            // modern() reads through the SessionAccess accessor, and
            // SessionLifecycle::clean() has already published a fresh
            // instance there via publishSession(). No shim-side
            // resolve step needed.
            $this->_data = &$_SESSION;
            $this->_cleansession = true;
            return true;
        }

        /* Fallback for legacy/test contexts without an injector. */

        // login.php and Auth_Application::transparent can call clean() before
        // setup() has opened the session. session_regenerate_id() then fails
        // with "Session ID cannot be regenerated when there is no active
        // session" and the cleanup is incomplete. Open the session first.
        if (!$this->_active) {
            $this->start();
        }

        // Make sure to force a completely new session ID and clear all
        // session data.
        session_regenerate_id(true);
        session_unset();
        $_SESSION = [];
        $this->_data = &$_SESSION;
        $this->_rebuildModern();
        $this->_start();

        $this->_cleansession = true;

        return true;
    }

    /**
     * Close the current session.
     *
     * Mirrors the modern session payload back into $_SESSION so PHP's save
     * handler writes the up-to-date data, then calls session_write_close().
     */
    public function close()
    {
        $this->_active = false;

        $lifecycle = $this->_resolveLifecycle();
        if ($lifecycle !== null) {
            // Lifecycle does the mirror + session_write_close().
            $lifecycle->close();
            return;
        }

        /* Fallback for legacy/test contexts without an injector. */
        $this->_mirrorToSession();
        session_write_close();
    }

    /**
     * Shutdown task: mirror the modern session payload into $_SESSION so the
     * native PHP save handler picks up scoped/encrypted writes when it runs
     * automatically at request end.
     *
     * close() does the same thing but also explicitly calls
     * session_write_close(). For requests that never call close() (the
     * common write-mode path), this shutdown hook is what carries the
     * modern data across to the persisted session.
     */
    public function shutdown()
    {
        if ($this->_active) {
            $this->_mirrorToSession();
        }
    }

    /**
     * Destroy session data.
     */
    public function destroy()
    {
        $lifecycle = $this->_resolveLifecycle();
        if ($lifecycle !== null) {
            // Lifecycle does session_destroy + $_SESSION reset + rebuild
            // HordeSession + Horde_Secret_Cbc::clearKey + clears lifecycle
            // markers. It also flips its own active flag and cleaned flag.
            $lifecycle->destroy();
            // modern() reads through the accessor; SessionLifecycle::
            // destroy() has already updated it. No shim-side re-resolve
            // needed.
            $this->_data = &$_SESSION;
            $this->_cleansession = true;
            return;
        }

        /* Fallback for legacy/test contexts without an injector. */
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $_SESSION = [];
        $this->_data = &$_SESSION;
        $this->_rebuildModern();
        $this->_cleansession = true;
    }

    /**
     * Is the current session active (read/write)?
     *
     * @return boolean  True if the current session is active.
     */
    public function isActive()
    {
        return $this->_active;
    }

    /* Session variable access. */

    /**
     * Does the session variable exist?
     *
     * @param string $app   Application name.
     * @param string $name  Session variable name.
     *
     * @return boolean  True if session variable exists.
     */
    public function exists($app, $name)
    {
        return $this->modern()->hasScoped($app, $name);
    }

    /**
     * Get the value of a session variable.
     *
     * Encoding/decoding (Horde_Pack-packed values, NOT_SERIALIZED-prefixed
     * strings) is owned by the modern {@see HordeSession}. The shim just
     * delegates and applies the legacy mask-based default-value semantics
     * (an absent value reads as [] under TYPE_ARRAY or stdClass under
     * TYPE_OBJECT) on top.
     *
     * @param string $app    Application name.
     * @param string $name   Session variable name.
     * @param integer $mask  One of:
     *   - Horde_Session::TYPE_ARRAY - Return an array value.
     *   - Horde_Session::TYPE_OBJECT - Return an object value.
     *
     * @return mixed  The value or null if the value doesn't exist.
     */
    public function get($app, $name, $mask = 0)
    {
        if ($this->modern()->hasScoped($app, $name)) {
            if ($this->modern()->isEncrypted($app, $name)) {
                return $this->modern()->getEncrypted($app, $name);
            }
            return $this->modern()->getScoped($app, $name);
        }

        if ($subkeys = $this->_subkeys($app, $name)) {
            $ret = [];
            foreach ($subkeys as $k => $v) {
                $ret[$k] = $this->get($app, $v, $mask);
            }
            return $ret;
        }

        /* @todo Deprecated. */
        if (is_string($name) && strpos($name, self::DATA) === 0) {
            return $this->retrieve($name);
        }

        switch ($mask) {
            case self::TYPE_ARRAY:
                return [];

            case self::TYPE_OBJECT:
                return new stdClass();
        }

        return null;
    }

    /**
     * Sets the value of a session variable.
     *
     * Encoding (Horde_Pack-packing for arrays/objects, NOT_SERIALIZED prefix
     * for strings, raw for other scalars) is owned by the modern
     * {@see HordeSession}. The shim just routes the value to the right
     * accessor: encrypted slots through {@see HordeSession::setEncrypted()},
     * everything else through {@see HordeSession::setScoped()}.
     *
     * The TYPE_ARRAY/TYPE_OBJECT masks are no-ops at runtime — modern
     * HordeSession infers the wire shape from the value type itself. The
     * constants are kept for source-compat with callers that pass them.
     *
     * @param string $app    Application name.
     * @param string $name   Session variable name.
     * @param mixed $value   Session variable value.
     * @param integer $mask  One of:
     *   - Horde_Session::TYPE_ARRAY: Force save as an array value (no-op).
     *   - Horde_Session::TYPE_OBJECT: Force save as an object value (no-op).
     *   - Horde_Session::ENCRYPT: Encrypt the value. (since 2.7.0)
     */
    public function set($app, $name, $value, $mask = 0)
    {
        if ($mask & self::ENCRYPT) {
            $this->modern()->setEncrypted($app, $name, $value);
            $this->sessionHandler->changed = true;
            return;
        }

        $this->modern()->setScoped($app, $name, $value);
        $this->sessionHandler->changed = true;
    }

    /**
     * Remove session key(s).
     *
     * @param string $app   Application name.
     * @param string $name  Session variable name.
     */
    public function remove($app, $name = null)
    {
        if (is_null($name)) {
            foreach ($this->modern()->keysForApp($app) as $key) {
                $this->modern()->removeScoped($app, $key);
            }
            $this->sessionHandler->changed = true;
        } elseif ($this->modern()->hasScoped($app, $name)) {
            $this->modern()->removeScoped($app, $name);
            $this->sessionHandler->changed = true;
        } else {
            foreach ($this->_subkeys($app, $name) as $val) {
                $this->remove($app, $val);
            }
        }
    }

    /**
     * Return the list of subkeys for a master key.
     *
     * @param string $app   Application name.
     * @param string $name  Session variable name.
     *
     * @return array  Subkeyname (keys) and session variable name (values).
     */
    private function _subkeys($app, $name)
    {
        $ret = [];

        if (!is_string($name) || $name === '') {
            return $ret;
        }
        if ($name[strlen($name) - 1] !== '/') {
            return $ret;
        }

        foreach ($this->modern()->keysForApp($app) as $k) {
            if (strpos($k, $name) === 0) {
                $ret[substr($k, strlen($name))] = $k;
            }
        }

        return $ret;
    }

    /* Session tokens. */

    /**
     * Returns a session-bound CSRF token.
     *
     * Backed by {@see ModernToken}: an HMAC over the per-session secret and a
     * fixed seed. NOT stable across calls within a session — the legacy
     * "stable random id stored in $_SESSION['horde']['session_token']" contract
     * is replaced with a stateless HMAC token. All known framework + app call
     * sites round-trip this value (emit, POST, verify), so the change is safe.
     *
     * @return string  Session token.
     */
    public function getToken()
    {
        return (string) $this->_tokenService()->generate(HordeSession::CSRF_SEED);
    }

    /**
     * Checks the validity of the session token.
     *
     * @param string $token  Token to check.
     *
     * @throws Horde_Exception
     */
    public function checkToken($token)
    {
        try {
            $valid = $this->_tokenService()->isValid(
                (string) $token,
                HordeSession::CSRF_SEED
            );
        } catch (TokenException $e) {
            throw new Horde_Exception('Invalid token!');
        }
        if (!$valid) {
            throw new Horde_Exception('Invalid token!');
        }
    }

    /**
     * Resolve the token service lazily, avoiding the circular dependency
     * between Horde_Session::__construct() and the legacy
     * TokenServiceFactory::create() path which reads $GLOBALS['session'].
     */
    private function _tokenService(): ModernToken
    {
        if ($this->explicitTokenService !== null) {
            return $this->explicitTokenService;
        }
        if ($this->tokenService !== null) {
            return $this->tokenService;
        }

        if (isset($GLOBALS['injector'])) {
            $factory = $GLOBALS['injector']->get(TokenServiceFactory::class);
            $this->tokenService = $factory->createForSession($this->modern());
            return $this->tokenService;
        }

        /* No injector available — use the deployment secret as a last
         * resort. This path is only hit in misbuilt test contexts. */
        $factory = new TokenServiceFactory($GLOBALS['injector'] ?? null);
        $this->tokenService = $factory->createFromDeploymentSecret();
        return $this->tokenService;
    }

    /* Session nonces. */

    /**
     * Returns a single-use, session nonce.
     *
     * @since 2.11.0
     *
     * @return string  Session nonce.
     */
    public function getNonce()
    {
        $id = strval(new Horde_Support_Randomid());

        $nonces = $this->_nonces();
        $nonces[] = $id;
        $this->modern()->setScoped('horde', self::NONCE_ID, array_values($nonces));
        $this->sessionHandler->changed = true;

        return $id;
    }

    /**
     * Checks the validity of the session nonce.
     *
     * @since 2.11.0
     *
     * @param string $nonce  Nonce to check.
     *
     * @throws Horde_Exception
     */
    public function checkNonce($nonce)
    {
        $nonces = $this->_nonces();
        if (($pos = array_search($nonce, $nonces, true)) === false) {
            throw new Horde_Exception('Invalid token!');
        }
        unset($nonces[$pos]);
        $this->modern()->setScoped('horde', self::NONCE_ID, array_values($nonces));
        $this->sessionHandler->changed = true;
    }

    /**
     * @return array<int, string>
     */
    private function _nonces(): array
    {
        $nonces = $this->modern()->getScoped('horde', self::NONCE_ID);

        return is_array($nonces) ? array_values($nonces) : [];
    }

    /* Session object storage (deprecated facades). */

    /**
     * @deprecated  Use Horde_Core_Cache_SessionObjects instead.
     */
    public function store($data, $prune = true, $id = null)
    {
        global $injector;

        if (is_null($id)) {
            $id = strval(new Horde_Support_Randomid());
        }

        $ob = new Horde_Core_Cache_SessionObjects();
        $ob->set($id, $injector->get('Horde_Pack')->pack($data));

        return $id;
    }

    /**
     * @deprecated  Use Horde_Core_Cache_SessionObjects instead.
     */
    public function retrieve($id)
    {
        global $injector;

        $ob = new Horde_Core_Cache_SessionObjects();
        try {
            return $injector->get('Horde_Pack')->unpack($ob->get($id));
        } catch (Horde_Pack_Exception $e) {
        }

        return null;
    }

    /**
     * @deprecated  Use Horde_Core_Cache_SessionObjects instead.
     */
    public function purge($id)
    {
        $ob = new Horde_Core_Cache_SessionObjects();
        return $ob->expire($id);
    }

    /* Internal helpers — modern <-> $_SESSION mirror plumbing. */

    /**
     * Mirror the modern session payload back into $_SESSION so PHP's save
     * handler writes the up-to-date data on shutdown.
     */
    private function _mirrorToSession(): void
    {
        $_SESSION = $this->modern()->toPayload();
        $this->_data = &$_SESSION;
    }

    /**
    /**
     * Rebuild the modern session and publish it to whatever access
     * layer is available.
     *
     * With an injector present, {@see SessionLifecycle::rebuildHordeSession()}
     * is the canonical path — but this helper is called from the shim's
     * *fallback* branches (when no lifecycle is wired) plus from the
     * `session_data` write path (line 342). In those cases we build a
     * fresh HordeSession ourselves and publish it to the accessor if we
     * have one; consumers reading through {@see modern()} pick up the
     * new value automatically.
     *
     * The `explicitModern` path is intentionally untouched: callers who
     * pinned a HordeSession at construction time (test factories,
     * legacy fixtures) opted out of accessor-based resolution and
     * expect their pinned instance to stay authoritative regardless of
     * `$_SESSION` churn.
     *
     * The standard injector-plus-accessor publish is delegated to
     * {@see PublishesModernSessionToAccessorTrait::publishModernSessionToAccessor()}
     * so {@see Horde_Session_Null} can reuse the exact same behaviour
     * without inheriting the two special branches this method wraps
     * around it.
     */
    private function _rebuildModern(): void
    {
        if ($this->explicitModern !== null) {
            // Legacy: instance was pinned at construction. Rebuild
            // means construct a fresh instance over the current
            // $_SESSION shape and swap it into the pin.
            $sid = (string) (session_id() ?: 'none');
            $this->explicitModern = new HordeSession(
                new SessionId($sid !== '' ? $sid : 'none'),
                $_SESSION ?? [],
            );
            return;
        }

        if (isset($GLOBALS['injector'])) {
            $this->publishModernSessionToAccessor();
            return;
        }

        /* Fallback for bootstrapping/test contexts without an injector. No
         * encryption closures available; encrypted reads will return raw bytes
         * and encrypted writes will fail loudly via setEncrypted(). Pin the
         * new instance via explicitModern so subsequent modern() reads
         * hit it. */
        $sid = (string) (session_id() ?: 'none');
        $this->explicitModern = new HordeSession(
            $sid !== '' ? new SessionId($sid) : new SessionId('none'),
            $_SESSION ?? [],
        );
    }
}
