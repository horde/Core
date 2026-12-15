<?php

use Horde\Exception\InvalidDataThrowable;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Copyright 2010-2026 Horde LLC (http://www.horde.org/)
 *
 * @author  Michael J. Rubinsky <mrubinsk@horde.org>
 * @package Core
 */

/**
 * Horde backend.
 *
 * Provides the communication between horde data and ActiveSync server.
 *
 * @author  Michael J. Rubinsky <mrubinsk@horde.org>
 * @author  Torben Dannhauer <torben@dannhauer.de>
 * @package Core
 */
class Horde_Core_ActiveSync_Driver extends Horde_ActiveSync_Driver_Base
{
    /**
     *  Server folder ids for non-email folders.
     *  We use the @ modifiers to avoid issues in the (fringe) case of
     *  having email folders named like contacts etc...
     */
    public const APPOINTMENTS_FOLDER_UID = '@Calendar@';
    public const CONTACTS_FOLDER_UID     = '@Contacts@';
    public const TASKS_FOLDER_UID        = '@Tasks@';
    public const NOTES_FOLDER_UID        = '@Notes@';

    public const SPECIAL_SENT            = 'sent';
    public const SPECIAL_SPAM            = 'spam';
    public const SPECIAL_TRASH           = 'trash';
    public const SPECIAL_DRAFTS          = 'drafts';
    public const SPECIAL_INBOX           = 'inbox';
    public const SPECIAL_OUTBOX          = 'outbox';

    public const FOLDER_PART_CLASS       = 0;
    public const FOLDER_PART_ID          = 1;

    /**
     * Lifetime (seconds) for cached mailbox/GAL Search and Find result lists.
     *
     * Long enough to cover iOS Find paging within one SearchId session;
     * short enough that a cancelled/restarted search (or an external delete)
     * does not keep serving stale UIDs for a day.
     *
     * @since 3.x
     */
    public const SEARCH_RESULT_CACHE_LIFETIME = 120;

    /**
     * Mappings for server uids -> display names. Populated in the const'r
     * so we can use localized text.
     *
     * @var array
     */
    protected $_displayMap = [];

    /**
     * Cache message stats
     *
     * @var array  An array of stat hashes
     */
    protected $_modCache;

    /**
     * Local cache of mail folders polled from IMAP.
     *
     * @var array|null
     */
    protected $_mailFolders = null;

    /**
     * Horde connector instance
     *
     * @var Horde_Core_ActiveSync_Connector
     */
    protected $_connector;

    /**
     * Local cache of folders polled from the various backends.
     *
     * @var array
     */
    protected $_folders = [];

    /**
     * Imap client adapter
     *
     * @var Horde_ActiveSync_Imap_Adapter
     */
    protected $_imap;

    /**
     * Authentication object
     *
     * @var Horde_Core_ActiveSync_Auth
     */
    protected $_auth;

    /**
     * Current process id
     *
     * @var integer
     */
    protected $_pid;

    /**
     * Local cache of last verb searches.
     *
     * @var array
     */
    protected $_verbs = [];

    /**
     * Cache object for storing search results etc.
     *
     * @var Horde_Cache
     */
    protected $_cache;

    /**
     * PSR-7 server request
     *
     * @var ServerRequestInterface
     */
    protected $_serverRequest;

    /**
     * Horde Registry
     *
     * @var Horde_Registry
     */
    protected $_registry;

    /**
     * Class => Id map
     *
     * @var array
     */
    protected $_classMap = [
        Horde_ActiveSync::CLASS_TASKS => self::TASKS_FOLDER_UID,
        Horde_ActiveSync::CLASS_CALENDAR => self::APPOINTMENTS_FOLDER_UID,
        Horde_ActiveSync::CLASS_CONTACTS => self::CONTACTS_FOLDER_UID,
        Horde_ActiveSync::CLASS_NOTES => self::NOTES_FOLDER_UID,
    ];

    /**
     * Const'r
     *
     * @param array $params  Configuration parameters:
     *   - logger: (Horde_Log_Logger) The logger.
     *             DEFAULT: none (No logging).
     *
     *   - state: (Horde_ActiveSync_State_Base) The state driver.
     *            DEFAULT: none (REQUIRED).
     *   - connector: (Horde_Core_ActiveSync_Connector) The connector object
     *                for communicating with the registry.
     *                DEFAULT: none (REQUIRED)
     *   - auth: (Horde_Core_ActiveSync_Auth) The auth object.
     *           DEFAULT: none (REQUIRED).
     *   - imap: (Horde_ActiveSync_Imap_Adapter) The IMAP adapter if email
     *           support is desired.
     *           DEFAULT: none (No email support will be provided).
     *   - cache: (Horde_Cache)  A cache object to store certain types of
     *                           data, such as mailbox search results.
     *                           @since 2.12.0
     */
    public function __construct(array $params = [])
    {
        $connector = self::extractArrayValue($params, 'connector');
        if ($connector instanceof Horde_Core_ActiveSync_Connector) {
            $this->_connector = $connector;
        } else {
            throw new InvalidArgumentException('Missing required connector object.');
        }

        $auth = self::extractArrayValue($params, 'auth');
        if ($auth instanceof Horde_Auth_Base) {
            $this->_auth = $auth;
        } else {
            throw new InvalidArgumentException('Missing required Auth object');
        }

        $serverRequest = self::extractArrayValue($params, 'serverrequest');
        if ($serverRequest instanceof ServerRequestInterface) {
            $this->_serverRequest = $serverRequest;
        } else {
            throw new InvalidArgumentException('Missing required PSR-7 ServerRequest object.');
        }

        $registry = self::extractArrayValue($params, 'registry');
        if ($registry instanceof Horde_Registry) {
            $this->_registry = $registry;
        } else {
            throw new InvalidArgumentException('Missing required Horde_Registry object.');
        }

        $this->_imap = self::extractArrayValue($params, 'imap');

        $this->_cache = self::extractArrayValue($params, 'cache');

        // Build the displaymap (@todo: make it static)
        $this->_displayMap = [
            self::APPOINTMENTS_FOLDER_UID => Horde_ActiveSync_Translation::t('Calendar'),
            self::CONTACTS_FOLDER_UID     => Horde_ActiveSync_Translation::t('Contacts'),
            self::TASKS_FOLDER_UID        => Horde_ActiveSync_Translation::t('Tasks'),
            self::NOTES_FOLDER_UID        => Horde_ActiveSync_Translation::t('Notes'),
        ];

        parent::__construct($params);
    }

    private static function extractArrayValue(array &$array, string $key)
    {
        if (isset($array[$key])) {
            $value = $array[$key];
            unset($array[$key]);
        } else {
            $value = null;
        }

        return $value;
    }

    /**
     * Set the logger.
     *
     * @param Horde_Log_Logger $logger  The logger.
     */
    public function setLogger($logger)
    {
        parent::setLogger($logger);
        $this->_connector->setLogger($logger);
        if (!empty($this->_imap)) {
            $this->_imap->setLogger($logger);
        }
    }

    /**
     * Authenticate to Horde
     *
     * @param string $username  The username to authenticate as (as passed by
     *                          the device).
     * @param string $password  The password
     * @param string $domain    The user domain (unused in this driver).
     *
     * @return mixed  Boolean true on success, boolean false on credential
     *                failure or Horde_ActiveSync::AUTH_REASON_*
     *                constant on policy failure.
     */
    public function authenticate($username, $password, $domain = null)
    {
        global $injector, $conf;

        // Initialize base auth state immediately so _authUser is always set,
        // even if we return a policy denial before the end of this method.
        parent::authenticate($username, $password, $domain);

        $this->_logger->info(
            sprintf(
                '%sHorde_Core_ActiveSync_Driver::authenticate() attempt for %s%s',
                str_repeat('-', 10),
                $username,
                str_repeat('-', 10)
            )
        );

        // Brute-force throttle. Track credential failures per (username, client
        // IP) in the cache and short-circuit once the configured threshold is
        // exceeded within the window, so the ActiveSync endpoint cannot be used
        // to bypass Horde's interactive-login protection. A successful
        // credential check clears the counter, so devices that authenticate
        // normally never accumulate. Automatically disabled when no cache
        // backend is configured or when explicitly turned off.
        $throttleKey = $this->_authThrottleKey($username);
        if ($this->_authThrottleExceeded($throttleKey)) {
            $injector->get('Horde_Log_Logger')->warn(sprintf(
                'ActiveSync: too many failed authentication attempts for user %s; temporarily refusing further attempts.',
                $username
            ));
            return Horde_ActiveSync::AUTH_REASON_UNAVAILABLE;
        }

        // First try transparent/X509. Happens for authtype == 'cert' || 'basic_cert'
        if ($conf['activesync']['auth']['type'] != 'basic') {
            if (!$this->_auth->transparent()) {
                $injector->get('Horde_Log_Logger')->notice(sprintf('Login failed ActiveSync client certificate for user %s.', $username));
                $this->_recordAuthFailure($throttleKey);
                return false;
            }
            if ($username != $GLOBALS['registry']->getAuth()) {
                $injector->get('Horde_Log_Logger')->notice(sprintf(
                    'Access granted based on transparent authentication of user %s, but ActiveSync client is requesting access for %s.',
                    $GLOBALS['registry']->getAuth(),
                    $username
                ));
                $GLOBALS['registry']->clearAuth();
                $this->_recordAuthFailure($throttleKey);
                return false;
            }
            $this->_logger->info(
                sprintf(
                    'Access granted based on transparent authentication for %s. Client certificate name: %s',
                    $GLOBALS['registry']->getAuth(),
                    $username
                )
            );
        }

        // Now check Basic. Happens for authtype == 'basic' || 'basic_cert'
        if ($conf['activesync']['auth']['type'] != 'cert') {
            try {
                $authResult = $this->_auth->authenticate($username, ['password' => $password]);
            } catch (Horde_Auth_Exception $e) {
                if ($e->getCode() == Horde_Auth::REASON_MESSAGE) {
                    // This error code would only happen if it's an error
                    // from the underlaying auth backend, and NOT an invalid
                    // authentication attempt.
                    $this->_logger->warn('Authentication server unavailable.');

                    // TODO: Remove BC shim
                    if (defined('Horde_ActiveSync::AUTH_REASON_UNAVAILABLE')) {
                        return constant('Horde_ActiveSync::AUTH_REASON_UNAVAILABLE');
                    }

                    return false;
                }
            }

            if (!$authResult) {
                $injector->get('Horde_Log_Logger')->notice(sprintf('Login failed from ActiveSync client for user %s.', $username));
                $this->_recordAuthFailure($throttleKey);
                return false;
            }
        }

        // Credentials verified successfully; clear any brute-force failure
        // counter for this (username, client IP) pair.
        $this->_clearAuthThrottle($throttleKey);

        // Get the username from the registry so we capture it after any
        // hooks were run on it. In some setups this can be empty even after
        // successful backend auth; fall back to the client-provided username
        // to avoid saving device state with a NULL user.
        $registryAuth = $GLOBALS['registry']->getAuth();
        if (!empty($registryAuth)) {
            $username = $registryAuth;
        } else {
            $this->_logger->warn(sprintf(
                'Registry auth is empty after successful ActiveSync authentication; falling back to provided username "%s".',
                (string) $username
            ));
        }
        $perms = $injector->get('Horde_Perms');
        if ($perms->exists('horde:activesync')) {
            // Check permissions to ActiveSync
            if (!$this->_getPolicyValue('activesync', $perms->getPermissions('horde:activesync', $username))) {
                $this->_logger->info(
                    sprintf(
                        'Access denied for user %s per policy settings.',
                        $username
                    )
                );
                return Horde_ActiveSync::AUTH_REASON_USER_DENIED;
            }
        }

        if (!$this->_ensureMailAuthenticated($username, $password)) {
            return Horde_ActiveSync::AUTH_REASON_UNAVAILABLE;
        }

        return true;
    }

    /**
     * Ensure the mail backend session exists when email sync is enabled.
     *
     * ActiveSync authenticates to Horde; mail operations need a separate
     * login to the mail app (including hordeauth transparent login to the
     * IMAP backend). Delegated to the registered 'mail' application via the
     * optional 'mail/ensureImapConnection' API method, so Core stays
     * agnostic of the concrete mail app.
     *
     * @param string $username  The authenticated Horde username.
     * @param string $password  The ActiveSync password.
     *
     * @return boolean  True if mail is not required or the connection is ready.
     */
    protected function _ensureMailAuthenticated($username, $password)
    {
        global $registry;

        if (empty($this->_imap)
            || !$registry->hasMethod('mail/ensureImapConnection')) {
            return true;
        }

        try {
            $registry->mail->ensureImapConnection([
                'userId' => $username,
                'password' => $password,
            ]);
        } catch (Horde_Exception $e) {
            $this->_logger->warn(sprintf(
                'ActiveSync: mail server authentication failed for user %s: %s',
                $username,
                $e->getMessage()
            ));
            return false;
        }

        return true;
    }

    /**
     * Build the cache key used to track failed authentication attempts for
     * brute-force throttling.
     *
     * @param string $username  The client-supplied username.
     *
     * @return string|null  The cache key, or null if throttling is not
     *                      available (no cache backend), disabled by
     *                      configuration, or no username was provided.
     */
    protected function _authThrottleKey($username)
    {
        global $conf;

        if (empty($this->_cache) || (string) $username === '') {
            return null;
        }
        if (isset($conf['activesync']['auth']['throttle']['enabled'])
            && !$conf['activesync']['auth']['throttle']['enabled']) {
            return null;
        }

        $ip = '';
        if (!empty($this->_serverRequest)) {
            $params = $this->_serverRequest->getServerParams();
            $ip = isset($params['REMOTE_ADDR']) ? (string) $params['REMOTE_ADDR'] : '';
        }

        return 'HCASD:authfail:'
            . hash('sha256', Horde_String::lower((string) $username) . '|' . $ip);
    }

    /**
     * Return the configured brute-force throttle limit and window.
     *
     * Configurable via $conf['activesync']['auth']['throttle']['max_attempts']
     * and ['window'] (seconds). Defaults to 15 failures per 300s, which is well
     * above what a normally-configured device produces but low enough to blunt
     * online password guessing.
     *
     * @return array  [max_attempts, window_seconds]
     */
    protected function _authThrottleLimits()
    {
        global $conf;

        $throttle = isset($conf['activesync']['auth']['throttle'])
            && is_array($conf['activesync']['auth']['throttle'])
            ? $conf['activesync']['auth']['throttle']
            : [];
        $max = isset($throttle['max_attempts']) ? (int) $throttle['max_attempts'] : 15;
        $window = isset($throttle['window']) ? (int) $throttle['window'] : 300;

        return [max($max, 1), max($window, 1)];
    }

    /**
     * Determine whether the failure count for the given key has reached the
     * configured threshold within the throttle window.
     *
     * @param string|null $key  The throttle cache key.
     *
     * @return boolean  True if further attempts should be refused.
     */
    protected function _authThrottleExceeded($key)
    {
        if ($key === null || empty($this->_cache)) {
            return false;
        }
        [$max, $window] = $this->_authThrottleLimits();

        return (int) $this->_cache->get($key, $window) >= $max;
    }

    /**
     * Record a failed authentication attempt for brute-force throttling.
     *
     * @param string|null $key  The throttle cache key (no-op if null).
     */
    protected function _recordAuthFailure($key)
    {
        if ($key === null || empty($this->_cache)) {
            return;
        }
        [, $window] = $this->_authThrottleLimits();
        $count = (int) $this->_cache->get($key, $window);
        $this->_cache->set($key, (string) ($count + 1), $window);
    }

    /**
     * Clear the failed authentication counter following a successful credential
     * check.
     *
     * @param string|null $key  The throttle cache key (no-op if null).
     */
    protected function _clearAuthThrottle($key)
    {
        if ($key === null || empty($this->_cache)) {
            return;
        }
        $this->_cache->expire($key);
    }

    /**
     * Clean up
     *
     * @see Horde_ActiveSync_Driver_Base#clearAuthentication()
     */
    public function clearAuthentication()
    {
        $this->_connector->clearAuth();
        $this->_logger->info(
            sprintf(
                'User %s logged off',
                $this->_user
            )
        );
        return true;
    }

    /**
     * Get the username for this request with Horde-specific resolution logic.
     *
     * Priority order:
     * 1. Authenticated user (from authenticate() flow)
     * 2. GET parameter ?User=username (Horde ActiveSync extension for device provisioning)
     * 3. Registry authenticated user (fallback for edge cases)
     *
     * @return string  The resolved username
     */
    public function getUser()
    {
        // Priority 1: Authenticated user (from parent::authenticate()).
        $user = parent::getUser();
        if (!empty($user)) {
            return $user;
        }

        // Priority 2: Registry authenticated user. An authenticated identity
        // MUST take precedence over any client-supplied value, so this is
        // checked before the ?User= query parameter.
        $registryUser = $this->_registry->getAuth();
        if (!empty($registryUser)) {
            return $registryUser;
        }

        // Priority 3: ?User= GET parameter (Horde-specific ActiveSync
        // extension). This is client-controlled and is NOT proof of identity.
        // It is only consulted here as a last resort so that device/state
        // resolution has a username to work with during the transparent
        // (X509 certificate) provisioning flow, before basic auth has run.
        // The certificate auth path in self::authenticate() verifies that this
        // value matches the certificate-authenticated identity (and clears the
        // session on mismatch) before any data is served, so it can never be
        // used on its own to impersonate another user.
        $queryParams = $this->_serverRequest->getQueryParams();
        if (!empty($queryParams['User'])) {
            $this->_logger->warn(sprintf(
                'ActiveSync: no authenticated user; falling back to client-supplied ?User=%s for user resolution. This value is verified against the authenticated identity before data is served.',
                $queryParams['User']
            ));
            return $queryParams['User'];
        }

        return $user;
    }

    /**
     * Resolve a task UID to its recurring series master when appropriate.
     *
     * @param string $uid  The mapped server UID
     * @param Horde_ActiveSync_Message_Task $message  The task object
     *
     * @return string
     */
    public function resolveTaskSeriesMasterUid(
        $uid,
        Horde_ActiveSync_Message_Task $message
    ) {
        return $this->_connector->tasks_resolveSeriesMasterUid($uid, $message);
    }

    /**
     * Setup sync parameters. The user provided here is the user the backend
     * will sync with. This allows you to authenticate as one user, and sync as
     * another, if the backend supports this (Horde does not).
     *
     * @param string $user      The username to sync as on the backend.
     *
     * @return boolean
     */
    public function setup($user)
    {
        parent::setup($user);
        $this->_modCache = [];
        return true;
    }

    /**
     * Get the wastebasket folder. If this returns false, imap deletions are
     * permanent. If it returns a valid mailbox, deletions are treated as moves
     * to this mailbox. Note that any collection class other than
     * Horde_ActiveSync::CLASS_EMAIL will return false.
     *
     * @return string|boolean  Returns name of the trash folder, or false
     *                         if not using a trash folder.
     */
    public function getWasteBasket($class)
    {
        if ($class != Horde_ActiveSync::CLASS_EMAIL) {
            return false;
        }
        $folders = $this->_getMailFolders();
        foreach ($folders as $folder) {
            if ($folder->type == Horde_ActiveSync::FOLDER_TYPE_WASTEBASKET) {
                return $folder->serverid;
            }
        }

        return false;
    }

    /**
     * Return an array of stats for the server's folder list.
     *
     * @return array|boolean  An array of folder stats
     *                        (@see self::statFolder()), or false if the folder
     *                        hierarchy could not be built and folder change
     *                        detection should be skipped this round.
     * @todo Horde 6 move to base class
     */
    public function getFolderList()
    {
        $this->_logger->meta('Horde_Core_ActiveSync_Driver::getFolderList()');
        try {
            $folderlist = $this->getFolders();
        } catch (Horde_ActiveSync_Exception $e) {
            // The folder hierarchy could not be built - the mail server is
            // temporarily unavailable or returned a hard error. Returning
            // false tells the state engine to skip folder-change detection
            // this round instead of computing a diff against an incomplete
            // hierarchy (which would delete the client's mail folders). The
            // device retries on the next sync. The root cause was already
            // logged once at its appropriate severity by the IMAP factory.
            return false;
        }
        $folders = [];
        foreach ($folderlist as $f) {
            $folders[] = $this->statFolder(
                $f->serverid,
                $f->parentid,
                $f->displayname,
                $f->_serverid,
                $f->type
            );
        }

        return $folders;
    }

    /**
     * Return an array of the server's folder objects.
     *
     * @return array  An array of Horde_ActiveSync_Message_Folder objects.
     * @throws Horde_ActiveSync_Exception_TemporaryFailure  If the mail server
     *         is temporarily unreachable (transient connection failure).
     */
    public function getFolders()
    {
        if (empty($this->_folders)) {
            ob_start();
            $multiplex = $this->_device->multiplex;
            try {
                $supported = $this->_connector->horde_listApis();
            } catch (Exception $e) {
                $this->_logger->err($e->getMessage());
                $this->_endBuffer();
                return [];
            }
            $folders = [];

            if (array_search('calendar', $supported) !== false) {
                $temp = $this->_connector->getFolders(Horde_ActiveSync::CLASS_CALENDAR, $multiplex);
                if (is_array($temp)) {
                    foreach ($temp as $id => $folder) {
                        try {
                            $temp_folder = $this->_getFolder(
                                Horde_ActiveSync::CLASS_CALENDAR . ':' . $id,
                                [
                                    'class' => Horde_ActiveSync::CLASS_CALENDAR,
                                    'primary' => $folder['primary'],
                                    'display' => $folder['display'],
                                ]
                            );
                            if (!empty($temp_folder)) {
                                $folders[] = $temp_folder;
                            } else {
                                $this->_logger->meta('Unable to find a useable calendar folder.');
                            }
                        } catch (Horde_ActiveSync_Exception $e) {
                        }
                    }
                } else {
                    try {
                        $temp_folder = $this->_getFolder($temp);
                        if (!empty($temp_folder)) {
                            $folders[] = $temp_folder;
                        } else {
                            $this->_logger->meta('Unable to find a useable calendar folder.');
                        }
                    } catch (Horde_ActiveSync_Exception $e) {
                        $this->_logger->meta('Unable to find a useable calendar folder.');
                    }
                }
            }

            if (array_search('contacts', $supported) !== false) {
                $temp = $this->_connector->getFolders(Horde_ActiveSync::CLASS_CONTACTS, $multiplex);
                if (is_array($temp)) {
                    foreach ($temp as $id => $folder) {
                        try {
                            $temp_folder = $this->_getFolder(
                                Horde_ActiveSync::CLASS_CONTACTS . ':' . $id,
                                [
                                    'class' => Horde_ActiveSync::CLASS_CONTACTS,
                                    'primary' => $folder['primary'],
                                    'display' => $folder['display'],
                                ]
                            );
                            if (!empty($temp_folder)) {
                                $folders[] = $temp_folder;
                            } else {
                                $this->_logger->meta('Unable to find a useable contacts folder.');
                            }
                        } catch (Horde_ActiveSync_Exception $e) {
                            $this->_logger->meta('Unable to find a useable contacts folder.');
                        }
                    }
                } else {
                    try {
                        $temp_folder = $this->_getFolder($temp);
                        if (!empty($temp_folder)) {
                            $folders[] = $temp_folder;
                        } else {
                            $this->_logger->meta('Unable to find a useable contacts folder.');
                        }
                    } catch (Horde_ActiveSync_Exception $e) {
                        $this->_logger->meta('Unable to find a useable contacts folder.');
                    }
                }
            }

            if (array_search('tasks', $supported) !== false) {
                $temp = $this->_connector->getFolders(Horde_ActiveSync::CLASS_TASKS, $multiplex);
                if (is_array($temp)) {
                    foreach ($temp as $id => $folder) {
                        try {
                            $temp_folder = $this->_getFolder(
                                Horde_ActiveSync::CLASS_TASKS . ':' . $id,
                                [
                                    'class' => Horde_ActiveSync::CLASS_TASKS,
                                    'primary' => $folder['primary'],
                                    'display' => $folder['display'],
                                ]
                            );
                            if (!empty($temp_folder)) {
                                $folders[] = $temp_folder;
                            } else {
                                $this->_logger->meta('Unable to find a useable tasks folder.');
                            }
                        } catch (Horde_ActiveSync_Exception $e) {
                            $this->_logger->meta('Unable to find a useable tasks folder.');
                        }
                    }
                } else {
                    try {
                        $temp_folder = $this->_getFolder($temp);
                        if (!empty($temp_folder)) {
                            $folders[] = $temp_folder;
                        } else {
                            $this->_logger->meta('Unable to find a useable tasks folder.');
                        }
                    } catch (Horde_ActiveSync_Exception $e) {
                        $this->_logger->meta('Unable to find a useable tasks folder.');
                    }
                }
            }

            if (array_search('notes', $supported) !== false) {
                $temp = $this->_connector->getFolders(Horde_ActiveSync::CLASS_NOTES, $multiplex);
                if (is_array($temp)) {
                    foreach ($temp as $id => $folder) {
                        try {
                            $temp_folder = $this->_getFolder(
                                Horde_ActiveSync::CLASS_NOTES . ':' . $id,
                                [
                                    'class' => Horde_ActiveSync::CLASS_NOTES,
                                    'primary' => $folder['primary'],
                                    'display' => $folder['display'],
                                ]
                            );
                            if (!empty($temp_folder)) {
                                $folders[] = $temp_folder;
                            } else {
                                $this->_logger->meta('Unable to find a useable notes folder.');
                            }
                        } catch (Horde_ActiveSync_Exception $e) {
                            $this->_logger->meta('Unable to find a useable notes folder.');
                        }
                    }
                } else {
                    try {
                        $temp_folder = $this->_getFolder($temp);
                    } catch (Horde_ActiveSync_Exception $e) {
                    }
                    if (!empty($temp_folder)) {
                        $folders[] = $temp_folder;
                    } else {
                        $this->_logger->meta('Unable to find a useable notes folder.');
                    }
                }
            }
            if ($this->_version > Horde_ActiveSync::VERSION_TWELVEONE
                && $GLOBALS['registry']->hasInterface('contacts')) {
                $folders[] = $this->_getFolder('RI', ['class' => 'RI']);
            }

            // Always return at least the "dummy" IMAP folders since some
            // clients refuse to consider a FOLDERSYNC successful without
            // at least an INBOX, even with email sync turned off.
            try {
                $folders = array_merge($folders, $this->_getMailFolders());
            } catch (Horde_ActiveSync_Exception $e) {
                // The mail folders could not be retrieved - either a transient
                // outage (Horde_ActiveSync_Exception_TemporaryFailure) or a
                // hard IMAP error. In neither case may we fall through to
                // returning a partial hierarchy that omits the mail folders:
                // FOLDERSYNC would diff against the reduced list and the client
                // could delete the user's mail folders. Propagate so the caller
                // (getFolderList()) can skip folder-change detection this round;
                // the device retries later. The root cause was already logged
                // once by the IMAP factory (NOTICE for transient, ERR for hard).
                $this->_endBuffer();
                throw $e;
            }

            $this->_endBuffer();

            $this->_folders = $folders;
        }

        return $this->_folders;
    }

    /**
     * Factory for creating new Horde_ActiveSync_Message_Folder objects from
     * within this class.
     *
     * For BC reasons, we need to still accept the *_FOLDER_UID constants
     * and they should represent folders that are multiplexed.
     *
     * @param string $id        The folder's server id.
     * @param array $params     Additional folder parameters:
     *   - class:   The collection class, a Horde_ActiveSync::CLASS_* constant
     *   - primary: This folder is the 'default' collection for this class.
     *   - display: The display name for FOLDER_TYPE_USER folders.
     *
     * @return Horde_ActiveSync_Message_Folder  The folder object.
     * @throws Horde_ActiveSync_Exception
     */
    protected function _getFolder($id, array $params = [])
    {
        if (empty($id)) {
            throw new Horde_ActiveSync_Exception();
        }

        // First check for legacy/multiplexed IDs.
        switch ($id) {
            case self::APPOINTMENTS_FOLDER_UID:
                return $this->_buildNonMailFolder(
                    $id,
                    0,
                    Horde_ActiveSync::FOLDER_TYPE_APPOINTMENT,
                    $this->_displayMap[self::APPOINTMENTS_FOLDER_UID]
                );

            case self::CONTACTS_FOLDER_UID:
                return $this->_buildNonMailFolder(
                    $id,
                    0,
                    Horde_ActiveSync::FOLDER_TYPE_CONTACT,
                    $this->_displayMap[self::CONTACTS_FOLDER_UID]
                );

            case self::TASKS_FOLDER_UID:
                return $this->_buildNonMailFolder(
                    $id,
                    0,
                    Horde_ActiveSync::FOLDER_TYPE_TASK,
                    $this->_displayMap[self::TASKS_FOLDER_UID]
                );

            case self::NOTES_FOLDER_UID:
                return $this->_buildNonMailFolder(
                    $id,
                    0,
                    Horde_ActiveSync::FOLDER_TYPE_NOTE,
                    $this->_displayMap[self::NOTES_FOLDER_UID]
                );
            case 'RI':
                return $this->_buildNonMailFolder(
                    'RI',
                    0,
                    Horde_ActiveSync::FOLDER_TYPE_RECIPIENT_CACHE,
                    'RI'
                );
        }

        // Either an email folder or a non-multiplexed non-email folder.
        // Check for a valid class.
        if (empty($params['class'])) {
            // Must be a mail folder
            $folders = $this->_getMailFolders();
            foreach ($folders as $folder) {
                if ($folder->_serverid == $id) {
                    return $folder;
                }
            }
            $this->_logger->err(sprintf('Folder %s unknown', $id));
            throw new Horde_ActiveSync_Exception(sprintf('Folder %s unknown', $id));
        }

        // Non-Multiplexed non-email collection?
        $primary = !empty($params['primary']);
        switch ($params['class']) {
            case Horde_ActiveSync::CLASS_CALENDAR:
                return $this->_buildNonMailFolder(
                    $id,
                    0,
                    $primary ? Horde_ActiveSync::FOLDER_TYPE_APPOINTMENT : Horde_ActiveSync::FOLDER_TYPE_USER_APPOINTMENT,
                    $params['display']
                );
            case Horde_ActiveSync::CLASS_CONTACTS:
                return $this->_buildNonMailFolder(
                    $id,
                    0,
                    $primary ? Horde_ActiveSync::FOLDER_TYPE_CONTACT : Horde_ActiveSync::FOLDER_TYPE_USER_CONTACT,
                    $params['display']
                );
            case Horde_ActiveSync::CLASS_TASKS:
                return $this->_buildNonMailFolder(
                    $id,
                    0,
                    $primary ? Horde_ActiveSync::FOLDER_TYPE_TASK : Horde_ActiveSync::FOLDER_TYPE_USER_TASK,
                    $params['display']
                );
            case Horde_ActiveSync::CLASS_NOTES:
                return $this->_buildNonMailFolder(
                    $id,
                    0,
                    $primary ? Horde_ActiveSync::FOLDER_TYPE_NOTE : Horde_ActiveSync::FOLDER_TYPE_USER_NOTE,
                    $params['display']
                );
        }
    }

    /**
     * Return a Horde_ActiveSync_Message_Folder object.
     *
     * @param string $id        The folder's server id.
     *
     * @return Horde_ActiveSync_Message_Folder
     * @throws Horde_ActiveSync_Exception
     */
    public function getFolder($id)
    {
        $folders = $this->getFolders();
        foreach ($folders as $folder) {
            if ($folder->_serverid == $id) {
                $this->_logger->meta(
                    sprintf(
                        'Returning folder %s (%s type %s) from Horde_Core_ActiveSync_Driver::getFolder()',
                        $id,
                        $folder->serverid,
                        $folder->type
                    )
                );
                return $folder;
            }
        }

        throw new Horde_ActiveSync_Exception(
            sprintf(
                'Folder: %s not found!',
                $id
            )
        );
    }

    /**
     * Parse a folderid.
     *
     * @param string $id           The folder id.
     * @param boolean $checkEmail  Verify $id is not an Email collection.
     *
     * @return string|array  A parsed folder array or
     *                       Horde_ActiveSync::CLASS_* constant.
     */
    protected function _parseFolderId($id, $checkEmail = false)
    {
        if ($id == 'RI') {
            return $id;
        }
        if (strpos($id, ':') === false) {
            switch ($id) {
                case self::APPOINTMENTS_FOLDER_UID:
                    return Horde_ActiveSync::CLASS_CALENDAR;
                case self::CONTACTS_FOLDER_UID:
                    return Horde_ActiveSync::CLASS_CONTACTS;
                case self::TASKS_FOLDER_UID:
                    return Horde_ActiveSync::CLASS_TASKS;
                case self::NOTES_FOLDER_UID:
                    return Horde_ActiveSync::CLASS_NOTES;
                default:
                    return Horde_ActiveSync::CLASS_EMAIL;
            }
        } else {
            $parts = explode(':', $id, 2);
            if (count($parts) == 2) {
                switch ($parts[self::FOLDER_PART_CLASS]) {
                    case Horde_ActiveSync::CLASS_CALENDAR:
                    case Horde_ActiveSync::CLASS_TASKS:
                    case Horde_ActiveSync::CLASS_CONTACTS:
                    case Horde_ActiveSync::CLASS_NOTES:
                        if ($checkEmail) {
                            $folders = $this->_getMailFolders();
                            foreach ($folders as $folder) {
                                if ($folder->_serverid == $id) {
                                    return Horde_ActiveSync::CLASS_EMAIL;
                                }
                            }
                        }
                        return $parts;
                }
            }
            return Horde_ActiveSync::CLASS_EMAIL;
        }
    }

    /**
     * Change a folder on the server.
     *
     * @param string $old_name  The server's existing folder id.
     * @param string $new_name  The new display name.
     * @param string $parent    The folder's parent server id, if needed.
     * @param string $uid       The existing folder uid, if this is an edit.
     *                          @since 2.5.0 (@todo Look at this for H6. It's
     *                          here now to save an extra DB lookup for data
     *                          we already have.)
     * @param  integer $type    The EAS Folder type. @since 2.12.0
     *
     * @return Horde_ActiveSync_Message_Folder
     * @throws Horde_ActiveSync_Exception
     */
    public function changeFolder($old_name, $new_name, $parent, $uid = null, $type = null)
    {
        $this->_logger->meta(
            sprintf(
                'Horde_Core_ActiveSync_Driver::changeFolder(%s, %s, %s, %s, %s)',
                $old_name,
                $new_name,
                $parent,
                $uid,
                $type
            )
        );

        // For FOLDERUPDATE requests, the EAS Folder type is not passed by
        // the client so we need to figure it out.
        if (empty($type) && !empty($old_name)) {
            $parts = $this->_parseFolderId($old_name, true);
            if (is_array($parts)) {
                $type = $parts[self::FOLDER_PART_CLASS];
            } else {
                $type = $parts;
            }
        }

        switch ($type) {
            case Horde_ActiveSync::CLASS_EMAIL:
            case Horde_ActiveSync::FOLDER_TYPE_USER_MAIL:
                if (!$old_name) {
                    try {
                        $serverid = $this->_imap->createMailbox($new_name, $parent);
                        $this->_logger->meta(
                            sprintf(
                                'New IMAP folder created: %s',
                                $serverid
                            )
                        );
                    } catch (Horde_ActiveSync_Exception $e) {
                        $this->_logger->err($e->getMessage());
                        throw $e;
                    }
                } else {
                    try {
                        $serverid = $this->_imap->renameMailbox($old_name, $new_name, $parent);
                        $uid = $this->_getFolderUidForBackendId($serverid, Horde_ActiveSync::FOLDER_TYPE_USER_MAIL, $old_name);
                    } catch (Horde_ActiveSync_Exception $e) {
                        $this->_logger->err($e->getMessage());
                        throw $e;
                    }
                }
                return $this->getFolder($serverid);

            case Horde_ActiveSync::CLASS_TASKS:
            case Horde_ActiveSync::FOLDER_TYPE_USER_TASK:
                $class = Horde_ActiveSync::CLASS_TASKS;
                $type = Horde_ActiveSync::FOLDER_TYPE_USER_TASK;
                break;

            case Horde_ActiveSync::CLASS_CALENDAR:
            case Horde_ActiveSync::FOLDER_TYPE_USER_APPOINTMENT:
                $class = Horde_ActiveSync::CLASS_CALENDAR;
                $type = Horde_ActiveSync::FOLDER_TYPE_USER_APPOINTMENT;
                break;

            case Horde_ActiveSync::CLASS_CONTACTS:
            case Horde_ActiveSync::FOLDER_TYPE_USER_CONTACT:
                $class = Horde_ActiveSync::CLASS_CONTACTS;
                $type = Horde_ActiveSync::FOLDER_TYPE_USER_CONTACT;
                break;
            case Horde_ActiveSync::CLASS_NOTES:
            case Horde_ActiveSync::FOLDER_TYPE_USER_NOTE:
                $class = Horde_ActiveSync::CLASS_NOTES;
                $type = Horde_ActiveSync::FOLDER_TYPE_USER_NOTE;
                break;

            default:
                throw new Horde_ActiveSync_Exception('Unsupported EAS Collection Class.');
        }

        if (!$old_name) {
            try {
                $id = $this->_connector->createFolder($class, $new_name);
            } catch (Horde_Exception $e) {
                $this->_logger->err($e->getMessage());
                throw new Horde_ActiveSync_Exception($e);
            }
        } else {
            if (empty($parts)) {
                $parts = $this->_parseFolderId($old_name);
            }
            if (is_array($parts)) {
                $id = $parts[self::FOLDER_PART_ID];
            } else {
                $id = $parts;
            }
            try {
                $this->_connector->changeFolder($class, $id, $new_name);
            } catch (Horde_Exception $e) {
                $this->_logger->err($e->getMessage());
                throw new Horde_ActiveSync_Exception($e);
            }
        }

        return $this->_buildNonMailFolder(
            $class . ':' . $id,
            Horde_ActiveSync::FOLDER_ROOT,
            $type,
            $new_name
        );
    }

    /**
     * Delete a folder on the server.
     *
     * @param string $id  The server's folder id.
     * @param string $parent  The folder's parent, if needed. @deprecated
     *
     * @throws Horde_ActiveSync_Exception_DeletionNotSupported,
     *         Horde_ActiveSync_Exception
     */
    public function deleteFolder($id, $parent = Horde_ActiveSync::FOLDER_ROOT)
    {
        $this->_logger->meta(
            sprintf(
                'Horde_Core_ActiveSync_Driver::deleteFolder(%s)',
                $id
            )
        );

        $parts = $this->_parseFolderId($id);
        if (is_array($parts)) {
            $folder_class = $parts[self::FOLDER_PART_CLASS];
            $folder_id = $parts[self::FOLDER_PART_ID];
        } else {
            $folder_class = $parts;
            $folder_id = $id;
        }

        switch ($folder_class) {
            case Horde_ActiveSync::CLASS_EMAIL:
            case Horde_ActiveSync::FOLDER_TYPE_USER_MAIL:
                try {
                    $this->_imap->deleteMailbox($folder_id);
                } catch (Horde_ActiveSync_Exception $e) {
                    if ($this->_isSpecialMailbox($folder_id)) {
                        throw new Horde_ActiveSync_Exception_DeletionNotSupported($e);
                    }
                    $this->_logger->err($e->getMessage());
                    throw $e;
                }
                break;

            case Horde_ActiveSync::CLASS_TASKS:
            case Horde_ActiveSync::CLASS_CALENDAR:
            case Horde_ActiveSync::CLASS_CONTACTS:
            case Horde_ActiveSync::CLASS_NOTES:
                $this->_connector->deleteFolder($folder_class, $folder_id);
        }
    }

    /**
     * Stat folder. Note that since the only thing that can ever change for a
     * folder is the name, we use that as the 'mod' value.
     *
     * @param string $id        The folder's EAS uid
     * @param mixed $parent     The parent folder (or 0 if none).
     * @param mixed $mod        Modification indicator. For folders, this is the
     *                          display name of the folder, since that's the
     *                          only thing that can change.
     * @param string $serverid  The backend serverid for this folder.
     * @param integer $type     The EAS folder type, a
     *                          Horde_ActiveSync::FOLDER_TYPE_* contant.
     *                          @since 2.12.0
     *
     * @return a stat hash:
     *   - id:        The activesync folder identifier.
     *   - mod:       The modification value.
     *   - parent:    The folder's parent id.
     *   - serverid:  The backend server's folder name for this folder.
     *   - type:      The EAS folder type. @since 2.12.0
     *
     * @todo Horde 6, move to the base class.
     */
    public function statFolder($id, $parent = '0', $mod = null, $serverid = null, $type = null)
    {
        $folder = [];
        $folder['id'] = $id;
        $folder['mod'] = empty($mod) ? $id : $mod;
        $folder['parent'] = $parent;
        $folder['serverid'] = !empty($serverid) ? $serverid : $id;
        $folder['type'] = !empty($type) ? $type : null;

        return $folder;
    }

    /**
     * Prefetch the IMAP status of the given mail folders in a single server
     * round trip where possible (LIST-STATUS), for consumption by the
     * subsequent per-collection change polling.
     *
     * Failures are non-fatal: the poll falls back to per-mailbox STATUS.
     *
     * @author Torben Dannhauer <torben@dannhauer.de>
     *
     * @param array $folders  An array of email backend folder ids.
     */
    public function prefetchFolderStatus(array $folders)
    {
        if (empty($this->_imap)) {
            return;
        }
        $folders = array_values(array_diff(array_unique($folders), ['OUTBOX']));
        if (count($folders) < 2) {
            return;
        }
        try {
            $this->_imap->prefetchStatus($folders);
        } catch (Horde_Exception $e) {
            // Non-fatal: ping() falls back to per-mailbox STATUS.
            $this->_logger->notice(sprintf(
                'Status prefetch failed, continuing with per-mailbox STATUS: %s',
                $e->getMessage()
            ));
        }
    }

    /**
     * Get a list of server changes that occured during the specified time
     * period.
     *
     * @param Horde_ActiveSync_Folder_Base $folder
     *      The ActiveSync folder object to request changes for.
     * @param integer $from_ts     The starting timestamp
     * @param integer $to_ts       The ending timestamp
     * @param integer $cutoffdate  The earliest date to retrieve back to.
     *
     * @param boolean $ping        If true, returned changeset may
     *                             not contain the full changeset, but rather
     *                             only a single change, designed only to
     *                             indicate *some* change has taken place. The
     *                             value should not be used to determine *what*
     *                             change has taken place.
     * @param boolean $ignoreFirstSync  If true, will not trigger an initial sync
     *                                  if $from_ts is 0. Needed to avoid race
     *                                  conditions when we don't have any history
     *                                  data. @since 2.6.0
     *                                  @todo If we can pass the synckey (
     *                                  perhaps as part of $folder), we can
     *                                  just look for synckey 0 to know when
     *                                  we CAN trigger an initial sync without
     *                                  this flag.
     * @param integer $maxitems         Maximum number of recipients for a RI
     *                                  collection. @since 2.12.0
     * @param boolean $refreshFilter    Force a SOFTDELETE operation and check
     *                                  for new items within the (newly changed)
     *                                  current FilterType interval.
     *                                  @since 2.19.0
     * @param integer $filtertype     The collection FilterType from the client.
     *                                  @since 3.0.0
     *
     * @return array  An array of hashes that contain the ids of items that have
     *                changed in the specified collection along with a 'type'
     *                flag that indicates the type of change.
     *
     * @throws  Horde_Exception_AuthenticationFailure  Thrown when the
     *          requested collection appears to be no longer available. For H6,
     *          we should have the application APIs be responsible for
     *          differentiating between deleted/not-visible.
     *
     * @todo H6 - Clean up method parameters, update parent class etc...
     *          - Return a new ids object.
     *          - Refactor to use a Repository pattern for each supported
     *            collection and move the bulk of the logic in the switch
     *            structure below to the various classes - and refactor out most
     *            of the stuff in the registry connector since the Repositories
     *            will handle the basic CRUD operations and change detection on
     *            each collection.
     *          - Use an object instead of hashes to return in the changes array
     *            to better define the available properties.
     */
    public function getServerChanges(
        $folder,
        $from_ts,
        $to_ts,
        $cutoffdate,
        $ping,
        $ignoreFirstSync = false,
        $maxitems = 100,
        $refreshFilter = false,
        $filtertype = 0
    ) {
        $this->_logger->meta(
            sprintf(
                'Horde_Core_ActiveSync_Driver::getServerChanges(%s, %u, %u, %u, %d, %s, %u, %s, %u)',
                $folder->serverid(),
                $from_ts,
                $to_ts,
                $cutoffdate,
                $ping,
                $ignoreFirstSync,
                $maxitems,
                $refreshFilter,
                $filtertype
            )
        );

        $changes = [
            'add' => [],
            'delete' => [],
            'modify' => [],
            'soft' => [],
        ];

        ob_start();
        switch ($folder->collectionClass()) {
            case Horde_ActiveSync::CLASS_CALENDAR:
                if ($folder->serverid() == self::APPOINTMENTS_FOLDER_UID) {
                    $server_id = null;
                } else {
                    $parts = $this->_parseFolderId($folder->serverid());
                    $server_id = $parts[self::FOLDER_PART_ID];
                }

                if ($from_ts == 0 && !$ignoreFirstSync) {
                    // Can't use History if it's a first sync
                    $startstamp = (int) $cutoffdate;
                    $endstamp = time() + 32140800; //60 * 60 * 24 * 31 * 12 == one year
                    try {
                        $changes['add'] = $this->_connector->calendar_listUids(
                            $startstamp,
                            $endstamp,
                            $server_id,
                            [
                                'hide_exceptions' => $this->_version < Horde_ActiveSync::VERSION_SIXTEEN,
                            ]
                        );
                    } catch (Horde_Exception_AuthenticationFailure $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_Exception $e) {
                        $this->_logger->err($e->getMessage());
                        $this->_endBuffer();
                        return [];
                    }
                    $folder->setSoftDeleteTimes($cutoffdate, time());
                } else {
                    try {
                        $changes = $this->_connector->getChanges('calendar', $from_ts, $to_ts, $server_id);
                    } catch (Horde_Exception_AuthenticationFailure $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_Exception $e) {
                        $this->_logger->err($e->getMessage());
                        $this->_endBuffer();
                        return [];
                    }

                    // Softdelete. We check this once per close-to 24 hour period,or
                    // if the FILTERTYPE range changes. We introduce an element of
                    // randomness in the time to help avoid a large number of
                    // clients performing a softdelete at once. It's 23 hours + some
                    // random number of minutes < 60.
                    //
                    // @todo We need to populate additional events if the FILTERTYPE
                    // is expanded, but we need to persist the previous FILTERTYPE
                    // so we know exactly which events we already have and which
                    // we don't (since we don't track the UIDs themselves).
                    if (!$ping) {
                        if (!$refreshFilter) {
                            $sd = $folder->getSoftDeleteTimes();
                            if ($sd[0] + 82800 + mt_rand(0, 3600) < time()) {
                                $from = $sd[1];
                            }
                        } else {
                            // Force refresh the FILTERTYPE.
                            $from = 0;
                        }
                        if (isset($from)) {
                            $this->_logger->meta('Polling for SOFTDELETE items in calendar collection');
                            $changes['soft'] = $this->_connector->softDelete(
                                'calendar',
                                $from,
                                $cutoffdate,
                                $server_id
                            );
                            $folder->setSoftDeleteTimes($cutoffdate, time());
                        }
                    }
                }
                break;

            case Horde_ActiveSync::CLASS_CONTACTS:
                // Multiplexed or multiple?
                if ($folder->serverid() == self::CONTACTS_FOLDER_UID) {
                    $server_id = null;
                } else {
                    $parts = $this->_parseFolderId($folder->serverid());
                    $server_id = $parts[self::FOLDER_PART_ID];
                }

                // Can't use History for first sync
                if ($from_ts == 0 && !$ignoreFirstSync) {
                    try {
                        $changes['add'] = $this->_connector->contacts_listUids($server_id);
                    } catch (Horde_Exception_AuthenticationFailure $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_Exception $e) {
                        $this->_logger->err($e->getMessage());
                        $this->_endBuffer();
                        return [];
                    }
                } else {
                    try {
                        $changes = $this->_connector->getChanges('contacts', $from_ts, $to_ts, $server_id);
                    } catch (Horde_Exception_AuthenticationFailure $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_Exception $e) {
                        $this->_logger->err($e->getMessage());
                        $this->_endBuffer();
                        return [];
                    }
                }
                break;

            case Horde_ActiveSync::CLASS_TASKS:
                // Multiplexed or multiple?
                if ($folder->serverid() == self::TASKS_FOLDER_UID) {
                    $server_id = null;
                } else {
                    $parts = $this->_parseFolderId($folder->serverid());
                    $server_id = $parts[self::FOLDER_PART_ID];
                }

                // Can't use History for first sync
                if ($from_ts == 0 && !$ignoreFirstSync) {
                    try {
                        $taskView = ((int) $filtertype
                            === Horde_ActiveSync::FILTERTYPE_INCOMPLETETASKS)
                            ? 0 // Nag::VIEW_INCOMPLETE
                            : 1; // Nag::VIEW_ALL
                        $changes['add'] = $this->_connector->tasks_listUids(
                            $server_id,
                            $taskView
                        );
                    } catch (Horde_Exception_AuthenticationFailure $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_Exception $e) {
                        $this->_logger->err($e->getMessage());
                        $this->_endBuffer();
                        return [];
                    }
                } else {
                    try {
                        $changes = $this->_connector->getChanges('tasks', $from_ts, $to_ts, $server_id);
                    } catch (Horde_Exception_AuthenticationFailure $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_Exception $e) {
                        $this->_logger->err($e->getMessage());
                        $this->_endBuffer();
                        return [];
                    }

                    if ((int) $filtertype === Horde_ActiveSync::FILTERTYPE_INCOMPLETETASKS) {
                        $changes = $this->_filterIncompleteTaskChanges($changes, $server_id);
                    }
                }

                if (!$ping
                    && $refreshFilter
                    && (int) $filtertype === Horde_ActiveSync::FILTERTYPE_INCOMPLETETASKS) {
                    try {
                        $changes['soft'] = array_values(array_unique(array_merge(
                            $changes['soft'],
                            $this->_connector->tasks_listUids($server_id, 2) // Nag::VIEW_COMPLETE
                        )));
                    } catch (Horde_Exception $e) {
                        $this->_logger->err($e->getMessage());
                    }
                }
                break;

            case Horde_ActiveSync::CLASS_NOTES:
                // Multiplexed or multiple?
                if ($folder->serverid() == self::NOTES_FOLDER_UID) {
                    $server_id = null;
                } else {
                    $parts = $this->_parseFolderId($folder->serverid());
                    $server_id = $parts[self::FOLDER_PART_ID];
                }

                // Can't use History for first sync
                if ($from_ts == 0 && !$ignoreFirstSync) {
                    try {
                        $changes['add'] = $this->_connector->notes_listUids($server_id);
                    } catch (Horde_Exception_AuthenticationFailure $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_Exception $e) {
                        $this->_logger->err($e->getMessage());
                        $this->_endBuffer();
                        return [];
                    }
                } else {
                    try {
                        $changes = $this->_connector->getChanges('notes', $from_ts, $to_ts, $server_id);
                    } catch (Horde_Exception_AuthenticationFailure $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_Exception $e) {
                        $this->_logger->err($e->getMessage());
                        $this->_endBuffer();
                        return [];
                    }
                }
                break;

            case 'RI':
                $folder->setChanges($this->_connector->getRecipientCache($maxitems));
                $changes = [
                    'add' => $folder->added(),
                    'delete' => $folder->removed(),
                    'modify' => [],
                    'soft' => []];
                break;

            case Horde_ActiveSync::CLASS_EMAIL:
                if (empty($this->_imap)
                    || $folder->serverid() == 'OUTBOX') {
                    $this->_endBuffer();
                    return [];
                }
                $this->_logger->meta(
                    sprintf(
                        '%s IMAP PREVIOUS MODSEQ: %d',
                        $folder->serverid(),
                        $folder->modseq()
                    )
                );
                if ($ping) {
                    try {
                        $ping_res = $this->_imap->ping($folder);
                        if ($ping_res) {
                            $changes['add'] = [1];
                        }
                    } catch (Horde_ActiveSync_Exception_StaleState $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_ActiveSync_Exception_FolderGone $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_Exception_AuthenticationFailure $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_Exception $e) {
                        $this->_logger->err($e->getMessage());
                        $this->_endBuffer();
                        return [];
                    }
                } else {
                    // SOFTDELETE, but only if we aren't refreshing FILTERTYPE.
                    // @todo - Move the soft delete check(s) into the AS library.
                    $soft = false;
                    if (!$refreshFilter) {
                        $sd = $folder->getSoftDeleteTimes();
                        if (empty($sd[0]) && empty($sd[1]) && !empty($cutoffdate)) {
                            // No SOFTDELETE performed, this is likely the first
                            // sync so we must prime the SOFTDELETE values.
                            $folder->setSoftDeleteTimes((int) $cutoffdate, time());
                        } else {
                            if ($sd[1] + 82800 + mt_rand(0, 3600) < time()) {
                                $soft = true;
                            } else {
                                $soft = false;
                            }
                        }
                    }

                    try {
                        $folder = $this->_imap->getMessageChanges(
                            $folder,
                            [
                                'sincedate' => (int) $cutoffdate,
                                'protocolversion' => $this->_version,
                                'softdelete' => $soft,
                                'refreshfilter' => $refreshFilter,
                            ]
                        );
                        // Poll the maillog for reply/forward state changes.
                        if (empty($GLOBALS['conf']['activesync']['no_maillogsync'])) {
                            $folder = $this->_getMaillogChanges($folder, $from_ts);
                        }
                    } catch (Horde_ActiveSync_Exception_StaleState $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_ActiveSync_Exception_FolderGone $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_Exception_AuthenticationFailure $e) {
                        $this->_endBuffer();
                        throw $e;
                    } catch (Horde_Exception $e) {
                        $this->_logger->err($e->getMessage());
                        $this->_endBuffer();
                        return [];
                    }
                    $changes['add'] = $folder->added();
                    $changes['delete'] = $folder->removed();
                    $changes['modify'] = $folder->changed();
                    $changes['soft'] = $folder->getSoftDeleted();
                }
        }

        // Short circuit initial sync.
        if (!$folder->haveInitialSync) {
            $this->_logger->meta('Initial sync, only sending UID.');
            $this->_endBuffer();
            $add = $changes['add'];
            $changes = null;
            return $add;
        }

        $results = [];
        foreach ($changes['add'] as $add) {
            $type = ($folder->collectionClass() == Horde_ActiveSync::CLASS_EMAIL
                     && $folder->serverid() == $this->getSpecialFolderNameByType(self::SPECIAL_DRAFTS))
                ? Horde_ActiveSync::CHANGE_TYPE_DRAFT
                : Horde_ActiveSync::CHANGE_TYPE_CHANGE;
            $results[] = [
                'id' => $add,
                'type' => $type,
                'flags' => Horde_ActiveSync::FLAG_NEWMESSAGE,
            ];
        }

        // For CLASS_EMAIL, flag/category changes are exported separately.
        // Draft folder content changes use CHANGE_TYPE_DRAFT for EAS 16.0+.
        if ($folder->collectionClass() == Horde_ActiveSync::CLASS_EMAIL) {
            $flags = $folder->flags();
            $categories = $folder->categories();
            $isDrafts = $this->_version >= Horde_ActiveSync::VERSION_SIXTEEN
                && $folder->serverid() == $this->getSpecialFolderNameByType(self::SPECIAL_DRAFTS);
            foreach ($changes['modify'] as $uid) {
                if ($isDrafts) {
                    $results[] = [
                        'id' => $uid,
                        'type' => Horde_ActiveSync::CHANGE_TYPE_DRAFT,
                    ];
                    continue;
                }
                if (!isset($flags[$uid])) {
                    continue;
                }

                $results[] = [
                    'id' => $uid,
                    'type' => Horde_ActiveSync::CHANGE_TYPE_FLAGS,
                    'flags' => $flags[$uid],
                    'categories' => $categories[$uid] ?? [],
                ];
            }
        } else {
            foreach ($changes['modify'] as $change) {
                $results[] = [
                    'id' => $change,
                    'type' => Horde_ActiveSync::CHANGE_TYPE_CHANGE,
                ];
            }
        }

        // Server Deletions and Softdeletions
        foreach ($changes['delete'] as $deleted) {
            $results[] = [
                'id' => $deleted,
                'type' => Horde_ActiveSync::CHANGE_TYPE_DELETE];
        }
        if (!empty($changes['soft'])) {
            foreach ($changes['soft'] as $deleted) {
                $results[] = [
                    'id' => $deleted,
                    'type' => Horde_ActiveSync::CHANGE_TYPE_SOFTDELETE,
                ];
            }
        }

        $this->_endBuffer();
        return $results;
    }

    /**
     * Obtain an ActiveSync message from the backend.
     *
     * @param string $folderid    The server's folder id this message is from
     * @param string $id          The server's message id
     * @param array  $collection  The colletion data. May contain things like:
     *   - mimesupport: (integer) Indicates if the device has MIME support.
     *                  DEFAULT: 0 (No MIME support)
     *   - truncation: (integer)  Non-MIME truncation limit. Anything larger
     *                            than this amount of bytes will be truncated.
     *                 DEFAULT: 0 (No truncation)
     *   - mimetruncation: (integer)  MIME truncation limit. Anything larger
     *                                than this amount of bytes will be
     *                                truncated.
     *                DEFAULT: 0 (No truncation)
     *   - bodyprefs: (array)  The bodypref array from the device.
     *   - type: (integer)     The Horde_ActiveSync::FOLDER_TYPE_* for this
     *                         collection.
     *
     * @return Horde_ActiveSync_Message_Base The message data
     * @throws Horde_ActiveSync_Exception, Horde_Exception_NotFound
     */
    public function getMessage($folderid, $id, array $collection)
    {
        $this->_logger->meta(
            sprintf(
                'Horde_Core_ActiveSync_Driver::getMessage(%s, %s)',
                $folderid,
                $id
            )
        );
        ob_start();
        $message = false;

        $folder_split = $this->_parseFolderId($folderid);
        if (is_array($folder_split)) {
            $folder_class = $folder_split[self::FOLDER_PART_CLASS];
        } else {
            $folder_class = $folder_split;
        }

        switch ($folder_class) {
            case Horde_ActiveSync::CLASS_CALENDAR:
                // Explicitly set the calendar to search if we are not using
                // multiplexed collections since multiple calendars may have
                // the same event UID.
                $folder_id = is_array($folder_split) ? $folder_split[self::FOLDER_PART_ID] : null;
                try {
                    $message = $this->_connector->calendar_export($id, [
                        'protocolversion' => $this->_version,
                        'truncation' => $collection['truncation'] ?? Horde_ActiveSync::TRUNCATION_9,
                        'bodyprefs' => $collection['bodyprefs'] ?? [],
                        'mimesupport' => $collection['mimesupport'] ?? 0], $folder_id);

                    // Nokia MfE requires the optional UID element.
                    if (!$message->getUid()) {
                        $message->setUid($id);
                    }
                } catch (Horde_Exception_NotFound $e) {
                    $this->_logger->err($e->getMessage());
                    $this->_endBuffer();
                    throw $e;
                } catch (Horde_Exception $e) {
                    $this->_logger->err($e->getMessage());
                    $this->_endBuffer();
                    throw new Horde_ActiveSync_Exception($e->getMessage());
                }
                break;

            case 'RI':
                $id = explode(':', $id);
                try {
                    $recipients = $this->_connector->contacts_search($id[0], ['recipient_cache_search' => true]);
                } catch (Horde_Exception_NotFound $e) {
                    $this->_logger->err($e->getMessage());
                    $this->_endBuffer();
                    throw $e;
                } catch (Horde_Exception $e) {
                    $this->_logger->err($e->getMessage());
                    $this->_endBuffer();
                    throw new Horde_ActiveSync_Exception($e->getMessage());
                }
                if (is_array($recipients) && count($recipients)) {
                    $row = array_pop(array_pop($recipients));
                    if (!count($row)) {
                        $row = [];
                    }
                } else {
                    $row = [];
                }
                $message = Horde_ActiveSync::messageFactory('RecipientInformation');
                $message->alias = !empty($row['alias']) ? $row['alias'] : $id[0];
                $message->email1address = !empty($row['email']) ? $row['email'] : $id[0];
                $message->fileas = empty($row['name']) ? $id[0] : $row['name'];
                $message->weightedrank = $id[1] + 1;
                break;

            case Horde_ActiveSync::CLASS_CONTACTS:
                try {
                    $message = $this->_connector->contacts_export($id, [
                        'protocolversion' => $this->_version,
                        'truncation' => $collection['truncation'] ?? Horde_ActiveSync::TRUNCATION_9,
                        'bodyprefs' => $collection['bodyprefs'] ?? [],
                        'mimesupport' => $collection['mimesupport'] ?? 0,
                        'device' => $this->_device]);
                } catch (Horde_Exception_NotFound $e) {
                    $this->_logger->err($e->getMessage());
                    $this->_endBuffer();
                    throw $e;
                } catch (Horde_Exception $e) {
                    $this->_logger->err($e->getMessage());
                    $this->_endBuffer();
                    throw new Horde_ActiveSync_Exception($e->getMessage());
                }
                break;

            case Horde_ActiveSync::CLASS_TASKS:
                try {
                    $message = $this->_connector->tasks_export($id, [
                        'protocolversion' => $this->_version,
                        'truncation' => $collection['truncation'] ?? Horde_ActiveSync::TRUNCATION_9,
                        'bodyprefs' => $collection['bodyprefs'] ?? [],
                        'mimesupport' => $collection['mimesupport'] ?? 0]);
                } catch (Horde_Exception_NotFound $e) {
                    $this->_logger->err($e->getMessage());
                    $this->_endBuffer();
                    throw $e;
                } catch (Horde_Exception $e) {
                    $this->_logger->err($e->getMessage());
                    $this->_endBuffer();
                    throw new Horde_ActiveSync_Exception($e->getMessage());
                }
                break;

            case Horde_ActiveSync::CLASS_NOTES:
                try {
                    $message = $this->_connector->notes_export($id, [
                        'protocolversion' => $this->_version,
                        'truncation' => $collection['truncation'] ?? Horde_ActiveSync::TRUNCATION_9,
                        'bodyprefs' => $collection['bodyprefs'] ?? [],
                        'mimesupport' => $collection['mimesupport'] ?? 0]);
                } catch (Horde_Exception_NotFound $e) {
                    $this->_logger->err($e->getMessage());
                    $this->_endBuffer();
                    throw $e;
                } catch (Horde_Exception $e) {
                    $this->_logger->err($e->getMessage());
                    $this->_endBuffer();
                    throw new Horde_ActiveSync_Exception($e->getMessage());
                }
                break;

            case Horde_ActiveSync::CLASS_EMAIL:
                // Get the message from the IMAP server.
                try {
                    $messages = $this->_imap->getMessages(
                        $folderid,
                        [$id],
                        [
                            'protocolversion' => $this->_version,
                            'truncation' => $collection['truncation'] ?? $collection['mimetruncation'] ?? false,
                            'bodyprefs'  => $collection['bodyprefs'] ?? [],
                            'bodypartprefs' => $collection['bodypartprefs'] ?? false,
                            'mimesupport' => $collection['mimesupport'] ?? 0,
                        ]
                    );
                } catch (Horde_ActiveSync_Exception $e) {
                    $this->_logger->err($e->getMessage());
                    $context = 'Protocol Version: ' . $this->_version . "\r\n"
                        . 'Truncation: ' . ($collection['truncation'] ?? $collection['mimetruncation'] ?? 'false') . "\r\n"
                        . 'BodyPrefs: ' . print_r($collection['bodyprefs'] ?? [], true) . "\r\n"
                        . 'BodyPartPrefs: ' . print_r($collection['bodypartprefs'] ?? 'false', true) . "\r\n"
                        . 'MimeSupport: ' . ($collection['mimesupport'] ?? 0);

                    $this->_logger->err($context);

                    $this->_endBuffer();
                    throw $e;
                }
                if (empty($messages)) {
                    $this->_endBuffer();
                    throw new Horde_Exception_NotFound();
                }
                $msg = array_pop($messages);
                $this->_postProcessMailMessage($msg, $folderid, $collection);
                $this->_endBuffer();
                return $msg;

            default:
                $this->_endBuffer();
                throw new Horde_ActiveSync_Exception(sprintf(
                    'Unsupported type: %s',
                    $folder_class
                ));
        }

        $this->_endBuffer();

        return $message;
    }

    /**
     * Obtain multiple email messages in a single IMAP fetch operation.
     *
     * Optimization used by the SYNC exporter: the returned array is keyed
     * by message uid and may omit ids that could not be fetched (e.g.
     * expunged messages); callers fall back to getMessage() for those,
     * preserving the per-message error semantics. Non-email folders are
     * not supported and return an empty array.
     *
     * @author Torben Dannhauer <torben@dannhauer.de>
     *
     * @param string $folderid   The server's folder id the messages are in.
     * @param array $ids         The IMAP message uids.
     * @param array $collection  The collection data.
     *
     * @return array  Horde_ActiveSync_Message_Mail objects keyed by uid.
     */
    public function getMessagesBulk($folderid, array $ids, array $collection)
    {
        $folder_split = $this->_parseFolderId($folderid);
        $folder_class = is_array($folder_split)
            ? $folder_split[self::FOLDER_PART_CLASS]
            : $folder_split;
        if ($folder_class != Horde_ActiveSync::CLASS_EMAIL || empty($this->_imap)) {
            return [];
        }

        $this->_logger->meta(
            sprintf(
                'Horde_Core_ActiveSync_Driver::getMessagesBulk(%s, [%d ids])',
                $folderid,
                count($ids)
            )
        );

        ob_start();
        try {
            $messages = $this->_imap->getMessages(
                $folderid,
                $ids,
                [
                    'protocolversion' => $this->_version,
                    'truncation' => $collection['truncation'] ?? $collection['mimetruncation'] ?? false,
                    'bodyprefs'  => $collection['bodyprefs'] ?? [],
                    'bodypartprefs' => $collection['bodypartprefs'] ?? false,
                    'mimesupport' => $collection['mimesupport'] ?? 0,
                    'uid_keys' => true,
                ]
            );
            foreach ($messages as $msg) {
                $this->_postProcessMailMessage($msg, $folderid, $collection);
            }
        } catch (Horde_Exception $e) {
            // Bulk fetch is an optimization only; the caller retries each
            // id individually via getMessage().
            $this->_logger->notice(
                sprintf(
                    'Bulk message fetch for %s failed: %s',
                    $folderid,
                    $e->getMessage()
                )
            );
            $messages = [];
        }
        $this->_endBuffer();

        return $messages;
    }

    /**
     * Apply post-fetch processing to an email message: last-verb lookup
     * from the maillog, draft flagging, and iTip response import.
     *
     * @param Horde_ActiveSync_Message_Mail $msg  The message object.
     * @param string $folderid                    The backend folder id.
     * @param array $collection                   The collection data.
     */
    protected function _postProcessMailMessage($msg, $folderid, array $collection)
    {
        // Check for verb status from the Maillog.
        if ($this->_version >= Horde_ActiveSync::VERSION_FOURTEEN) {
            $last = null;
            if (!empty($msg->messageid)) {
                $last = $this->_getLastVerb($msg->messageid);
            }
            if (!empty($last)) {
                switch ($last['action']) {
                    case 'reply':
                    case 'reply_list':
                        $msg->lastverbexecuted = Horde_ActiveSync_Message_Mail::VERB_REPLY_SENDER;
                        break;
                    case 'reply_all':
                        $msg->lastverbexecuted = Horde_ActiveSync_Message_Mail::VERB_REPLY_ALL;
                        break;
                    case 'forward':
                        $msg->lastverbexecuted = Horde_ActiveSync_Message_Mail::VERB_FORWARD;
                }
                $msg->lastverbexecutiontime = new Horde_Date($last['ts']);
            } else {
                // No maillog found, double check the IMAP flags.
                // We favor the Maillog since EAS allows for a complete log
                // of actions - and it requires a timestamp.
                if ($msg->answered) {
                    $msg->lastverbexecuted = Horde_ActiveSync_Message_Mail::VERB_REPLY_SENDER;
                    $msg->lastverbexecutiontime = new Horde_Date(time());
                } elseif ($msg->forwarded) {
                    $msg->lastverbexecuted = Horde_ActiveSync_Message_Mail::VERB_FORWARD;
                    $msg->lastverbexecutiontime = new Horde_Date(time());
                }
            }
        }

        // Is this from the draft folder?
        if ($this->_version >= Horde_ActiveSync::VERSION_SIXTEEN
            && !empty($collection['type'])
            && $collection['type'] == Horde_ActiveSync::FOLDER_TYPE_DRAFTS) {
            $msg->isdraft = true;
        }

        // Should we import an iTip response if we have one and we are in
        // the INBOX?
        if ($folderid == 'INBOX'
            && $this->_version >= Horde_ActiveSync::VERSION_TWELVE
            && $msg->contentclass == 'urn:content-classes:calendarmessage') {

            switch ($msg->messageclass) {
                case 'IPM.Schedule.Meeting.Resp.Pos':
                case 'IPM.Schedule.Meeting.Resp.Neg':
                case 'IPM.Schedule.Meeting.Resp.Tent':
                    $addr = new Horde_Mail_Rfc822_Address($msg->from);
                    $rq = $msg->meetingrequest;
                    $vEvent = $rq ? $rq->getvEvent() : null;
                    if ($vEvent === null) {
                        break;
                    }
                    $this->_connector->calendar_import_attendee(
                        $vEvent,
                        $addr->bare_address
                    );
            }
        }
    }

    /**
     * Return the specified attachment.
     *
     * @param string $name  The attachment identifier. For this driver, this
     *                      consists of 'mailbox:uid:mimepart'
     * @param array $options  Any options requested. Currently supported:
     *  - stream: (boolean) Return a stream resource for the mime contents.
     *            DEFAULT: true (Return a stream resource for the 'data' value).
     *
     * @return array  The attachment in the form of an array with the following
     *                structure:
     * array('content-type' => {the content-type of the attachement},
     *       'data'         => {the raw attachment data})
     */
    public function getAttachment($name, array $options = [])
    {
        $options = array_merge(['stream' => true], $options);
        [$mailbox, $uid, $part] = explode(':', $name);
        $atc = $this->_imap->getAttachment($mailbox, $uid, $part);

        return [
            'content-type' => $atc->getType(),
            'data' => $atc->getContents(['stream' => $options['stream']]),
        ];
    }

    /**
     * Return Horde_Imap_Message_Mail object represented by the specified
     * longid. Used to fetch email objects from a search result, which only
     * returns a 'longid'.
     *
     * @param string $longid         The unique search result identifier.
     *                               Consists of mailbox:uid E.g, INBOX:110
     * @param array $bodyprefs       The bodypreference array.
     * @param integer $mimesupport   Mimesupport flag.
     *                               A Horde_ActiveSync::MIME_SUPPORT_* constant.
     *
     * @return Horde_ActiveSync_Message_Base  The message requested.
     */
    public function itemOperationsFetchMailbox(
        $longid,
        array $bodyprefs,
        $mimesupport = 0
    ) {
        [$mailbox, $uid] = explode(':', $longid);
        return $this->getMessage(
            $mailbox,
            $uid,
            [
                'bodyprefs' => $bodyprefs,
                'mimesupport' => $mimesupport]
        );
    }

    /**
     * Resolve mailbox:uid for ItemOperations when the client sends a virtual
     * folder id from unified Find search (e.g. iOS M&lt;uid&gt;).
     *
     * @author Torben Dannhauer <torben@dannhauer.de>
     *
     * @param integer $uid  IMAP message UID.
     *
     * @return string|null
     */
    public function resolveLongIdForUid(int $uid): ?string
    {
        return $this->_imap->resolveLongIdForUid($uid);
    }

    /**
     * Return the specified attachement data for an ITEMOPERATIONS request.
     *
     * @param string $filereference  The attachment identifier.
     *
     * @return Horde_ActiveSync_Message_AirSyncBaseFileAttachment
     */
    public function itemOperationsGetAttachmentData($filereference)
    {
        // @todo Slight issue here. Since the filereferences that had previously
        // been returned to the client for email attachments only contain
        // the mailbox name/uid/part of the message, leaving things as-is would
        // mean that a mailbox named 'calendar' would break this code.
        // To deal with that cleanly, we really need to prepend 'mail'
        // to all email attachments, but this would require a resync of all
        // clients to be sure the new filereferences are sent. For now, do
        // some sniffing to try to figure it out.
        //
        // Calendar would have 4 parts, so check that first.
        $name_parts = explode(':', $filereference, 4);
        if ($name_parts[0] == 'calendar' && !empty($name_parts[3])) {
            $att = $atc = $this->_connector->calendar_getAttachment($filereference);
        } else {
            $att = $this->getAttachment($filereference);
        }
        $airatt = Horde_ActiveSync::messageFactory('AirSyncBaseFileAttachment');
        $airatt->data = $att['data'];
        $airatt->contenttype = $att['content-type'];

        return $airatt;
    }

    /**
     * Return a documentlibrary item.
     *
     * @param string $linkid  The linkid
     * @param array $cred     A credential array:
     *   - username: A hash with 'username' and 'domain' key/values.
     *   - password: User password
     *
     * @return array An array containing the data and metadata:
     */
    public function itemOperationsGetDocumentLibraryLink($linkid, $cred)
    {
        $file = $this->_connector->files_browse($linkid);
        return array_pop($file);
    }

    /**
     * Empty specified mailbox.
     *
     * @param array $params An array of parameters:
     *   - folderid: The backend folderid of the mailbox to empty.
     *   - subfolders: IGNORED for now.
     *
     * @throws Horde_ActiveSync_Exception
     * @since 2.14.0
     */
    public function itemOperationsEmptyFolder($params)
    {
        $this->_imap->emptyMailbox($params['folderid']);
    }

    /**
     * Get message stat data
     *
     * @see Horde_ActiveSync_Driver_Base#statMessage($folderId, $id)
     */
    public function statMessage($folderid, $id)
    {
        return $this->_smartStatMessage($folderid, $id, true);
    }

    /**
     * Delete a message
     *
     * @param string $folderid      The folder id
     * @param array $ids            The message ids to delete
     * @param boolean $instanceids  If true, $ids is a hash of
     *                              uids => instanceids. @since 2.23.0
     *
     * @return array  An array of succesfully deleted messages (currently
     *                only guarenteed for email messages).
     */
    public function deleteMessage($folderid, array $ids, $instanceids = false)
    {
        $this->_logger->meta(
            sprintf(
                'Horde_Core_ActiveSync_Driver::deleteMessage() %s: %s %s',
                $folderid,
                print_r($ids, true),
                $instanceids
            )
        );

        $parts = $this->_parseFolderId($folderid);
        if (is_array($parts)) {
            $class = $parts[self::FOLDER_PART_CLASS];
            $folder_id = $parts[self::FOLDER_PART_ID];
        } else {
            $class = $parts;
            $folder_id = null;
        }
        ob_start();
        $results = $ids;

        switch ($class) {
            case Horde_ActiveSync::CLASS_CALENDAR:
                // Keep $ids as an array for the catch-path foreach below.
                // Callers pass [uid => instanceid] when $instanceids is true
                // (see Horde_ActiveSync_Connector_Importer).
                if ($instanceids) {
                    $instanceid = reset($ids);
                    $deleteIds = key($ids);
                } else {
                    $instanceid = false;
                    $deleteIds = $ids;
                }
                try {
                    $this->_logger->meta(
                        sprintf(
                            'calendar_delete: %s %s %s',
                            is_array($deleteIds) ? implode(',', $deleteIds) : $deleteIds,
                            $folder_id,
                            $instanceid
                        )
                    );
                    $this->_connector->calendar_delete($deleteIds, $folder_id, $instanceid);
                } catch (Horde_Exception $e) {
                    // Since we don't get back successfully deleted ids and we can
                    // can pass an array of ids to delete, we need to see what ids
                    // were deleted if there was an error.
                    // @todo For Horde 6, the API should return successfully
                    // deleted ids.
                    $this->_logger->err($e->getMessage());
                    $success = [];
                    $checkIds = is_array($deleteIds) ? $deleteIds : [$deleteIds];
                    foreach ($checkIds as $uid) {
                        if ($mod_time = $this->_connector->calendar_getActionTimestamp($uid, 'delete', $folder_id)) {
                            $success[] = $uid;
                        }
                    }
                    $results = $success;
                }
                break;

            case Horde_ActiveSync::CLASS_CONTACTS:
                try {
                    $this->_connector->contacts_delete($ids);
                } catch (Horde_Exception $e) {
                    $this->_logger->err($e->getMessage());
                    // Since we don't get back successfully deleted ids and we can
                    // can pass an array of ids to delete, we need to see what ids
                    // were deleted if there was an error.
                    // @todo For Horde 6, the API should return successfully
                    // deleted ids.
                    $this->_logger->err($e->getMessage());
                    $success = [];
                    foreach ($ids as $uid) {
                        if ($mod_time = $this->_connector->contacts_getActionTimestamp($uid, 'delete', $folder_id)) {
                            $success[] = $uid;
                        }
                    }
                    $results = $success;
                }
                break;

            case Horde_ActiveSync::CLASS_TASKS:
                try {
                    $this->_connector->tasks_delete($ids);
                } catch (Horde_Exception $e) {
                    $this->_logger->err($e->getMessage());
                    // Since we don't get back successfully deleted ids and we can
                    // can pass an array of ids to delete, we need to see what ids
                    // were deleted if there was an error.
                    // @todo For Horde 6, the API should return successfully
                    // deleted ids.
                    $this->_logger->err($e->getMessage());
                    $success = [];
                    foreach ($ids as $uid) {
                        if ($mod_time = $this->_connector->tasks_getActionTimestamp($uid, 'delete', $folder_id)) {
                            $success[] = $uid;
                        }
                    }
                    $results = $success;
                }
                break;

            case Horde_ActiveSync::CLASS_NOTES:
                $results = [];
                foreach ($ids as $uid) {
                    try {
                        $this->_connector->notes_delete($uid, $folder_id);
                        $results[] = $uid;
                    } catch (Horde_Exception_NotFound $e) {
                        $this->_logger->err($e->getMessage());
                        // Deleting a missing item is idempotent from the client
                        // perspective, and should not block other deletes in
                        // the same SYNC request.
                        $results[] = $uid;
                    } catch (Horde_Exception $e) {
                        $this->_logger->err($e->getMessage());
                        // Since we don't get back successfully deleted ids and we can
                        // can pass an array of ids to delete, we need to see what ids
                        // were deleted if there was an error.
                        // @todo For Horde 6, the API should return successfully
                        // deleted ids.
                        if ($mod_time = $this->_connector->notes_getActionTimestamp($uid, 'delete', $folder_id)) {
                            $results[] = $uid;
                        }
                    }
                }
                break;
            default:
                // Must be mail folder
                try {
                    $results = $this->_imap->deleteMessages($ids, $folderid);
                    $this->_bumpMailboxSearchCacheGeneration();
                } catch (Horde_ActiveSync_Exception $e) {
                    $this->_logger->err($e->getMessage());
                }
        }
        $this->_endBuffer();

        return $results;
    }

    /**
     * Move message
     *
     * @param string $folderid     Existing folder id.
     * @param array $ids           Message UIDs to move. @todo For H6 this
     *                             should take a single id. We can't bulk
     *                             move them for other reasons.
     * @param string $newfolderid  The new folder id to move to.
     *
     * @return array  An array of successfully moved messages with
     *                the old UIDs as keys and new UIDs as values.
     *
     * @throws Horde_ActiveSync_Exception
     */
    public function moveMessage($folderid, array $ids, $newfolderid)
    {
        $this->_logger->meta(
            sprintf(
                'Horde_Core_ActiveSync_Driver::moveMessage(%s, [%s], %s)',
                $folderid,
                implode(',', $ids),
                $newfolderid
            )
        );

        $parts = $this->_parseFolderId($folderid);
        if (is_array($parts)) {
            $folder_class = $parts[self::FOLDER_PART_CLASS];
            $folder_id = $parts[self::FOLDER_PART_ID];
        } else {
            $folder_class = $parts;
            $folder_id = null;
        }
        $move_res = [];
        ob_start();
        switch ($folder_class) {
            case Horde_ActiveSync::CLASS_CALENDAR:
                $parts = $this->_parseFolderId($newfolderid);
                if (is_array($parts)) {
                    $newfolderid = $parts[self::FOLDER_PART_ID];
                }
                if ($res = $this->_connector->calendar_move(array_pop($ids), $folder_id, $newfolderid)) {
                    $move_res[$res] = $res;
                }
                break;
            case Horde_ActiveSync::CLASS_CONTACTS:
            case Horde_ActiveSync::CLASS_TASKS:
            case Horde_ActiveSync::CLASS_NOTES:
                $this->_endBuffer();
                // Not supported, so just drop through to return the empty array.
                break;
            default:
                $move_res = $this->_imap->moveMessage($folderid, $ids, $newfolderid);
                $this->_bumpMailboxSearchCacheGeneration();
        }
        $this->_endBuffer();

        return $move_res;
    }

    /**
     * Add/Edit a message
     *
     * @param string $folderid  The server id of the message's folder.
     * @param string $id        The server's uid for the message if this is a
     *                          change to an existing message, false if new.
     * @param Horde_ActiveSync_Message_Base $message The activesync message.
     * @param Horde_ActiveSync_Device $device        The device information
     *        @since 2.5.0
     *
     * @return array|boolean    A stat array if successful, otherwise false.
     *   Contains the following keys:
     *   - id: (mixed)  The UID of the message/item.
     *   - mod: (mixed) A value to indicate the last modification.
     *   - flags: (array) An array of flag chagnes, empty array if no changes.
     *   - categories: (array|boolean) An array of EAS categories for email
     *        messages that exist as IMAP flags, false if no changes.
     *   - atchash: (array|boolean) An array of clientid->filereference
     *         mappings for file attachment changes made to appointment
     *         or draft email folders. @since 2.27.0
     *  - conversationid: (hex encoded opaque value) The conversationid value
     *         if adding Draft email message. @since 2.28.0
     *  - conversationindex: (integer) The conversation index value if adding
     *         Draft email message @since 2.28.0
     *
     *   On failure: false for a server-side error the client may retry, or
     *   an array with only an 'error' key holding the
     *   Horde_ActiveSync_Request_Sync::STATUS_* code to report for the item
     *   (STATUS_INVALID when the backend rejected the client data).
     */
    public function changeMessage($folderid, $id, Horde_ActiveSync_Message_Base $message, $device)
    {
        $this->_logger->meta(
            sprintf(
                'Horde_Core_ActiveSync_Driver::changeMessage(%s, %s ...)',
                $folderid,
                $id
            )
        );

        // Short circuit OUTBOX modifications to work around broken clients.
        if ($folderid == 'OUTBOX') {
            return false;
        }

        ob_start();

        $folder_split = $this->_parseFolderId($folderid);
        if (is_array($folder_split)) {
            $folder_class = $folder_split[self::FOLDER_PART_CLASS];
            $server_id = $folder_split[self::FOLDER_PART_ID];
        } else {
            $folder_class = $folder_split;
            $server_id = null;
        }

        $stat = false;

        switch ($folder_class) {
            case Horde_ActiveSync::CLASS_CALENDAR:
                if (!$id) {
                    try {
                        $results = $this->_connector->calendar_import($message, $server_id);
                    } catch (Horde_Exception $e) {
                        return $this->_importFailure($e, $folderid, $id);
                    }
                    $stat = [
                        'mod' => $this->getSyncStamp($folderid),
                        'id' => $results['uid'],
                        'flags' => 1,
                        'atchash' => $results['atchash'],
                    ];
                } else {
                    // ActiveSync messages do NOT contain the serverUID value, put
                    // it in ourselves so we can have it during import/change.
                    $message->setServerUID($id);
                    try {
                        $results = $this->_connector->calendar_replace($id, $message, $server_id);
                    } catch (Horde_Exception $e) {
                        return $this->_importFailure($e, $folderid, $id);
                    }
                    $stat = $this->_smartStatMessage($folderid, $id, false);
                    // @todo Remove this check in H6, when the API always returns.
                    if (!empty($results)) {
                        $stat['atchash'] = !empty($results['atchash'])
                            ? $results['atchash']
                            : false;
                    }
                }
                break;

            case Horde_ActiveSync::CLASS_CONTACTS:
                if (!$id) {
                    try {
                        $id = $this->_connector->contacts_import($message, $server_id);
                    } catch (Horde_Exception $e) {
                        return $this->_importFailure($e, $folderid, $id);
                    }
                    $stat = ['mod' => $this->getSyncStamp($folderid), 'id' => $id, 'flags' => 1];
                } else {
                    try {
                        $this->_connector->contacts_replace($id, $message);
                    } catch (Horde_Exception $e) {
                        return $this->_importFailure($e, $folderid, $id);
                    }
                    $stat = $this->_smartStatMessage($folderid, $id, false);
                }
                break;

            case Horde_ActiveSync::CLASS_TASKS:
                if (!$id) {
                    try {
                        $id = $this->_connector->tasks_import($message, $server_id);
                    } catch (Horde_Exception $e) {
                        return $this->_importFailure($e, $folderid, $id);
                    }
                    $stat = ['mod' => $this->getSyncStamp($folderid), 'id' => $id, 'flags' => 1];
                } else {
                    try {
                        $this->_connector->tasks_replace($id, $message);
                    } catch (Horde_Exception $e) {
                        return $this->_importFailure($e, $folderid, $id);
                    }
                    $stat = $this->_smartStatMessage($folderid, $id, false);
                }
                break;

            case Horde_ActiveSync::CLASS_NOTES:
                if (!$id) {
                    try {
                        $id = $this->_connector->notes_import($message, $server_id);
                    } catch (Horde_Exception $e) {
                        return $this->_importFailure($e, $folderid, $id);
                    }
                    $stat = ['mod' => $this->getSyncStamp($folderid), 'id' => $id, 'flags' => 1];
                } else {
                    try {
                        $this->_connector->notes_replace($id, $message);
                    } catch (Horde_Exception $e) {
                        return $this->_importFailure($e, $folderid, $id);
                    }
                    $stat = $this->_smartStatMessage($folderid, $id, false);
                }
                break;

            default:
                if ($message instanceof Horde_ActiveSync_Message_Mail) {
                    $stat = [
                        'id' => $id,
                        'mod' => 0,
                        'flags' => [],
                        'categories' => false,
                    ];

                    // Check for draft sync.
                    if ($this->_version >= Horde_ActiveSync::VERSION_SIXTEEN
                        && $folderid == $this->getSpecialFolderNameByType(self::SPECIAL_DRAFTS)) {

                        // POOMMAIL2:Send on a Drafts-folder Sync Add/Modify
                        // sends via SMTP and removes the draft (not SendMail).
                        if ($message->send) {
                            $draft_folder = $this->getSpecialFolderNameByType(
                                self::SPECIAL_DRAFTS
                            );
                            $draft = new Horde_Core_ActiveSync_Mail_Draft(
                                $this->_imap,
                                $this->_user,
                                $this->_version
                            );
                            $draft->setDraftMessage($message);
                            if ($id) {
                                try {
                                    $draft->getExistingDraftMessage(
                                        $draft_folder,
                                        $id
                                    );
                                } catch (Horde_ActiveSync_Exception $e) {
                                    // Stale UID from client; treat as new.
                                }
                            }

                            try {
                                $this->sendMail(
                                    $draft->toRfc822Stream(),
                                    false,
                                    false,
                                    false,
                                    true
                                );
                            } catch (Horde_ActiveSync_Exception $e) {
                                $this->_logger->err($e->getMessage());
                                $this->_endBuffer();
                                return false;
                            }

                            if ($id) {
                                $this->deleteMessage($draft_folder, [$id]);
                            }

                            $this->_endBuffer();
                            return [
                                'id' => $id ?: 0,
                                'mod' => 0,
                                'flags' => [],
                            ];
                        }

                        // Adding or changing a draft email.
                        if ($message->airsyncbasebody) {
                            $draft_folder = $this->getSpecialFolderNameByType(
                                self::SPECIAL_DRAFTS
                            );
                            $draft = new Horde_Core_ActiveSync_Mail_Draft(
                                $this->_imap,
                                $this->_user,
                                $this->_version
                            );

                            // Load the existing draft before setDraftMessage so
                            // attachment carry-over works, and so a missing/
                            // stale Modify ServerId fails before MIME build.
                            if ($id) {
                                try {
                                    $draft->getExistingDraftMessage(
                                        $draft_folder,
                                        $id
                                    );
                                } catch (Horde_ActiveSync_Exception $e) {
                                    // Modify with a missing/stale UID must not
                                    // append a new draft (retries after a lost
                                    // Sync response would otherwise duplicate
                                    // unbounded). Importer short-circuits when
                                    // the prior apply was recorded; this is
                                    // defense in depth when that record is absent.
                                    $this->_logger->notice(
                                        sprintf(
                                            'Draft Modify for missing UID %s in %s; refusing append-as-new.',
                                            $id,
                                            $draft_folder
                                        )
                                    );
                                    $this->_endBuffer();
                                    return false;
                                }
                            }

                            $draft->setDraftMessage($message);

                            // Append the message and return results.
                            $results = $draft->append($draft_folder);
                            $stat['id'] = $results['uid'];
                            $stat['atchash'] = $results['atchash'];
                            $stat['conversationid'] = bin2hex($message->subject);
                            $stat['conversationindex'] = time();

                            $this->_endBuffer();
                            return $stat;
                        }
                    }

                    if ($message->read !== '') {
                        $this->setReadFlag($folderid, $id, $message->read);
                        $stat['flags'] = array_merge(
                            $stat['flags'],
                            ['read' => $message->read]
                        );

                        // Do RFC 3798 MDN checks. If $message->read is being set to
                        // FLAG_READ_SEEN, then we *might* be able to send one.
                        if ($message->read == Horde_ActiveSync_Message_Mail::FLAG_READ_SEEN) {
                            $this->_logger->meta('Checking for MDN');
                            $mdn = new Horde_Core_ActiveSync_Mdn(
                                $folderid,
                                $id,
                                $this->_imap,
                                $this->_connector
                            );
                            if ($mdn->mdnCheck()) {
                                $this->_logger->meta('Sending MDN');
                            }
                        }
                    }

                    if ($message->propertyExists('flag')) {
                        if (!$message->flag) {
                            $message->flag = Horde_ActiveSync::messageFactory('Flag');
                        }
                        $this->_imap->setMessageFlag($folderid, $id, $message->flag);
                        $stat['flags'] = array_merge(
                            $stat['flags'],
                            ['flagged' => $message->flag->flagstatus]
                        );
                    }
                    if ($message->propertyExists('categories')
                        && $message->categories) {
                        // We *try* to make sure the category is added as a custom
                        // IMAP flag. This might fail in some edge cases, like e.g.
                        // with non-ascii characters.
                        $this->_connector->mail_ensureMessageFlags($message->categories);
                        $this->_imap->categoriesToFlags($folderid, $message->categories, $id);
                        $stat['categories'] = $message->categories;
                    }
                } else {
                    $this->_endBuffer();
                    return false;
                }
        }
        $this->_endBuffer();

        return $stat;
    }

    /**
     * Returns search results for the given search parameters.
     *
     * @param Horde_ActiveSync_Search_Params $params  The search parameters.
     *
     * @return Horde_ActiveSync_Search_Results  The search results.
     *
     */
    public function getSearchResults(Horde_ActiveSync_Search_Params $params): Horde_ActiveSync_Search_Results
    {
        $type = Horde_String::lower($params->type);
        $rows = null;
        $progress = $params->options['progress'] ?? null;
        $cache_key = null;

        if ($this->_cache) {
            $cache_key = $this->_searchResultsCacheKey($type, $params);
            if ($this->_cache->exists($cache_key, self::SEARCH_RESULT_CACHE_LIFETIME)) {
                if ($params->rebuildResults) {
                    $this->_cache->expire($cache_key);
                } else {
                    $decoded = json_decode(
                        (string) $this->_cache->get(
                            $cache_key,
                            self::SEARCH_RESULT_CACHE_LIFETIME
                        ),
                        true
                    );
                    if (is_array($decoded)) {
                        $rows = $decoded;
                    }
                }
            }
        }

        if ($rows === null) {
            // A progress callback writes WBXML keep-alives to the client;
            // capturing stdout would swallow them.
            $captureOutput = !is_callable($progress);
            if ($captureOutput) {
                ob_start();
            }
            try {
                switch ($type) {
                    case 'gal':
                        $rows = $this->_searchGal($params->query, $params->options, $params->deepTraversal);
                        break;
                    case 'mailbox':
                        $rows = $this->_searchMailbox($params->query, $params->options, $params->deepTraversal);
                        break;
                    case 'documentlibrary':
                        foreach ($params->query[0] as $q) {
                            if (!empty($q['DocumentLibrary:LinkId'])) {
                                $rows = $this->_connector->files_browse($q['DocumentLibrary:LinkId']);
                            }
                        }
                        break;
                }
            } catch (Horde_ActiveSync_Exception $e) {
                $this->_logger->err($e->getMessage());
                $rows = null;
            }

            if ($captureOutput) {
                $this->_endBuffer();
            }

            if ($rows !== null && $this->_cache && $cache_key !== null) {
                $truncated = is_object($params->options['stats'] ?? null)
                    && !empty($params->options['stats']->truncated);
                if (!$truncated) {
                    $this->_cache->set(
                        $cache_key,
                        json_encode($rows),
                        self::SEARCH_RESULT_CACHE_LIFETIME
                    );
                }
            }
        }


        if ($rows === null) {
            $total = 0;
        } else {
            $total = count($rows);
            if ($params->limit > 0) {
                $rows = array_slice($rows, $params->start, $params->limit);
            }
        }

        return new Horde_ActiveSync_Search_Results(
            total: $total,
            rows: $rows,
            status: 0 /* not yet used */
        );
    }

    /**
     * Build the Horde_Cache key for a Search/Find result list.
     *
     * The key includes:
     * - a per-user mailbox generation counter (bumped on delete/move)
     * - Find SearchId when present (new search session → miss; paging → hit)
     * - query + deepTraversal + options, excluding Range and runtime callbacks
     *   so Find pages (0-100, 100-200) share one cached hit list
     *
     * @param string                           $type    Lowercased search type.
     * @param Horde_ActiveSync_Search_Params   $params  Search parameters.
     *
     * @return string
     */
    protected function _searchResultsCacheKey(
        string $type,
        Horde_ActiveSync_Search_Params $params
    ): string {
        $cacheOptions = $params->options;
        unset(
            $cacheOptions['progress'],
            $cacheOptions['deadline'],
            $cacheOptions['stats'],
            $cacheOptions['range']
        );

        $auth = (string) $GLOBALS['registry']->getAuth();
        $gen = ($type === 'mailbox')
            ? $this->_getMailboxSearchCacheGeneration($auth)
            : 0;
        $session = ($params->searchId !== null && $params->searchId !== '')
            ? hash('md5', $params->searchId)
            : '0';

        return sprintf(
            'HCASD:%s:%s:g%d:s%s:%s',
            $type,
            $auth,
            $gen,
            $session,
            hash('md5', serialize([
                $params->query,
                $params->deepTraversal,
                $cacheOptions,
            ]))
        );
    }

    /**
     * Cache key for the per-user mailbox search generation counter.
     *
     * @param string $auth  Authenticated user.
     *
     * @return string
     */
    protected function _mailboxSearchCacheGenerationKey(string $auth): string
    {
        return 'HCASD:mailbox:gen:' . $auth;
    }

    /**
     * Current mailbox search-cache generation for $auth.
     *
     * @param string $auth  Authenticated user.
     *
     * @return int
     */
    protected function _getMailboxSearchCacheGeneration(string $auth): int
    {
        if (empty($this->_cache) || $auth === '') {
            return 0;
        }

        return (int) $this->_cache->get(
            $this->_mailboxSearchCacheGenerationKey($auth),
            0
        );
    }

    /**
     * Invalidate all cached mailbox Search/Find hit lists for the current user.
     *
     * Bumps a generation counter embedded in cache keys so backends that cannot
     * list keys by prefix still drop stale result sets on the next lookup.
     */
    protected function _bumpMailboxSearchCacheGeneration(): void
    {
        if (empty($this->_cache)) {
            return;
        }

        $auth = (string) $GLOBALS['registry']->getAuth();
        if ($auth === '') {
            return;
        }

        $key = $this->_mailboxSearchCacheGenerationKey($auth);
        $gen = (int) $this->_cache->get($key, 0) + 1;
        // Keep the generation longer than result TTLs so bumps are not lost.
        $this->_cache->set(
            $key,
            (string) $gen,
            max(86400, self::SEARCH_RESULT_CACHE_LIFETIME * 10)
        );
    }

    /**
     * Returns Find command results.
     *
     * @author Torben Dannhauer <torben@dannhauer.de>
     *
     * @param Horde_ActiveSync_Find_Params $params      Find parameters.
     * @param array                        $bodyprefs     Body preferences.
     * @param integer                      $mimesupport MIME support flag.
     *
     * @return Horde_ActiveSync_Find_Results
     */
    public function getFindResults(
        Horde_ActiveSync_Find_Params $params,
        array $bodyprefs = [],
        $mimesupport = 0
    ): Horde_ActiveSync_Find_Results {
        unset($bodyprefs, $mimesupport);

        try {
            $searchParams = Horde_ActiveSync_Find_QueryMapper::toSearchParams($params);
            $results = $this->getSearchResults($searchParams);

            if ($results->rows === null) {
                return new Horde_ActiveSync_Find_Results(
                    Horde_ActiveSync_Request_Find::STATUS_SUCCESS,
                    Horde_ActiveSync_Request_Find::STORE_STATUS_SERVERERR,
                    0,
                    null
                );
            }

            return new Horde_ActiveSync_Find_Results(
                Horde_ActiveSync_Request_Find::STATUS_SUCCESS,
                Horde_ActiveSync_Request_Find::STORE_STATUS_SUCCESS,
                $results->total,
                $results->rows
            );
        } catch (Horde_ActiveSync_Exception $e) {
            $this->_logger->err($e->getMessage());
        }

        return new Horde_ActiveSync_Find_Results(
            Horde_ActiveSync_Request_Find::STATUS_SUCCESS,
            Horde_ActiveSync_Request_Find::STORE_STATUS_SERVERERR,
            0,
            null
        );
    }

    /**
     * Sends the email represented by the rfc822 string received by the PIM.
     *
     * @param mixed $rfc822             The rfc822 mime message, a string or
     *                                  stream resource.
     * @param integer|boolean $forward  The UID of the message, if forwarding or
     *                                  true if forwarding and EAS >= 14.0
     * @param integer|boolean $reply    The UID of the message if replying or
     *                                  true if replying and EAS >= 14.0
     * @param string $parent            The collection id of parent message if
     *                                  forwarding/replying.
     * @param boolean $save             Save in sent messages.
     * @param Horde_ActiveSync_Message_SendMail $message  The entire message
     *                          object for EAS 14+ requests. @since 2.5.0
     * @todo H6 - Either make this take an options array or break it into two
     *            separate methods - one for EAS < 14 and one for EAS > 14.
     *
     * @return boolean
     * @throws Horde_ActiveSync_Exception
     */
    public function sendMail(
        $rfc822,
        $forward = false,
        $reply = false,
        $parent = false,
        $save = true,
        ?Horde_ActiveSync_Message_SendMail $message = null
    ) {
        // Ignore if we do not support email operations.
        // @TODO: This assumes the only way to not have an imap object is
        // if we turn off email support. We should probably make this a flag.
        if (empty($this->_imap)) {
            $this->_logger->notice('No IMAP object. Ignoring.');
            return true;
        }

        ob_start();
        $mailer = new Horde_Core_ActiveSync_Mail($this->_imap, $this->_user, $this->_version);
        $raw_message = $message
            ? new Horde_ActiveSync_Rfc822($message->mime)
            : new Horde_ActiveSync_Rfc822($rfc822);
        $mailer->setRawMessage($raw_message);

        // Replace the entire original MIME part? Save in sent?
        if ($message) {
            $mailer->replacemime = $message->replacemime;
            $save = $message->saveinsent;
        }

        // [Smart]Reply/[Smart]Forward?
        if ($forward || $reply) {
            $source = $message->source;
            if ($source->longid) {
                [$folderid, $itemid] = explode(':', $source->longid, 2);
            } elseif ($forward === true || $reply === true) {
                $folderid = $source->folderid;
                $itemid = $source->itemid;
            }
            try {
                // In EAS 16.0, forwardees are passed as forwardee objects in
                // the forwardees property.
                if ($forward === true) {
                    if ($message && !empty($message->forwardees)) {
                        $forwardees = $message->forwardees;
                    } else {
                        $forwardees = [];
                    }
                    $mailer->setForward($folderid, $itemid, $forwardees);
                } elseif (!empty($forward)) {
                    $mailer->setForward($parent, $forward);
                }
                if ($reply === true) {
                    $mailer->setReply($folderid, $itemid);
                } elseif (!empty($reply)) {
                    $mailer->setReply($parent, $reply);
                }
            } catch (Horde_ActiveSync_Exception $e) {
                $this->_logger->err($e->getMessage());
                $this->_endBuffer();
                throw $e;
            }
        }

        try {
            $mailer->send();
            $this->_logger->meta(
                sprintf(
                    'Message-ID: \'%s\' successfully sent.',
                    $mailer->headers['Message-ID']
                )
            );
        } catch (Horde_ActiveSync_Exception $e) {
            $this->_logger->err($e->getMessage());
            $this->_logger->err(
                sprintf(
                    'Message headers: %s',
                    $mailer->headers->toString()
                )
            );
            $this->_endBuffer();
            throw $e;
        }

        if ($save) {
            $sf = $this->getSpecialFolderNameByType(self::SPECIAL_SENT);
            if (!empty($sf)) {
                $this->_logger->meta(
                    sprintf(
                        'Preparing to copy Message-ID: \'%s\' to \'%s\'.',
                        $mailer->headers['Message-ID'],
                        $sf
                    )
                );
                $flags = [Horde_Imap_Client::FLAG_SEEN];

                // Ignore issues sending to sent, in case the folder isn't
                // available.
                try {
                    $this->_imap->appendMessage($sf, $mailer->getSentMail(), $flags);
                    $this->_logger->meta(
                        sprintf(
                            'Message-ID: \'%s\' appended to \'%s\'.',
                            $mailer->headers['Message-ID'],
                            $sf
                        )
                    );
                } catch (Horde_ActiveSync_Exception $e) {
                    $this->_logger->err($e->getMessage());
                }
            }
        }

        // Attempt to write forward/reply state.
        if ($this->_version > Horde_ActiveSync::VERSION_TWELVEONE && $mailer->id) {
            $this->_logger->meta(
                sprintf(
                    'Logging LASTVERBEXECUTED to Maillog: %s, %s, %s',
                    $mailer->reply ? 'reply' : 'forward',
                    $mailer->imapMessage->getHeaders()->getValue('Message-ID'),
                    $mailer->headers->getValue('To')
                )
            );
            $this->_connector->mail_logMaillog(
                $mailer->reply ? 'reply' : 'forward',
                $mailer->imapMessage->getHeaders()->getValue('Message-ID'),
                $mailer->forward ? $mailer->headers->getValue('To') : null,
                $save ? $sf : null
            );
            $this->_imap->setImapFlag(
                $mailer->parentFolder,
                $mailer->id,
                $mailer->reply
                    ? Horde_ActiveSync::IMAP_FLAG_REPLY
                    : Horde_ActiveSync::IMAP_FLAG_FORWARD
            );
        }

        // Attempt to log the recipient.
        $this->_logger->meta('Logging recipients for RI.');
        $action = $mailer->reply
            ? 'reply'
            : ($mailer->forward ? 'forward' : 'new');
        try {
            $this->_connector->mail_logRecipient(
                $action,
                $mailer->headers->getValue('To'),
                $mailer->headers->getValue('Message-ID')
            );
        } catch (Horde_Exception $e) {
            $this->_logger->err($e->getMessage());
        }
        $this->_endBuffer();
        return true;
    }

    /**
     * Set the read (\seen) flag on the specified message.
     *
     * @param string $folderId  The folder id containing the message.
     * @param string $id        The message uid.
     * @param integer $flags    The value to set the flag to.
     *
     * @deprecated Will be removed in Horde 6. Here for BC with
     *             Horde_ActiveSync 2.4
     */
    public function setReadFlag($folderId, $id, $flags)
    {
        $this->_imap->setReadFlag($folderId, $id, $flags);
    }

    /**
     * Return the server id of the specified special folder type.
     *
     * @param string $type  The self::SPECIAL_* constant.
     *
     * @return string|boolean  The folder's server id or false on failure.
     */
    public function getSpecialFolderNameByType($type)
    {
        try {
            $folders = $this->_imap->getSpecialMailboxes();
        } catch (Horde_ActiveSync_Exception $e) {
            $this->_logger->err($e->getMessage());
            return false;
        }
        $folder = $folders[$type];
        if (!is_null($folder)) {
            return $folder->value;
        }

        return false;
    }

    /**
     * Build a stat structure for an email message.
     *
     * @param string $folderid   The mailbox name.
     * @param integer|array $id  The message(s) to stat (IMAP UIDs).
     *
     * @return array
     */
    public function statMailMessage($folderid, $id)
    {
        // I can't think of a time when we would actually need to hit the
        // server. As long as 'mod' is 0, this should be fine as we don't
        // track flag conflicts.
        return [
            'id' => $id,
            'mod' => 0,
            'flags' => false];
    }

    /**
     * Return the security policies.
     *
     * @param boolean|array $device  The device information sent by EAS 14.1
     *                               set to false otherwise.
     * @return array  An array of provisionable properties and values.
     */
    public function getCurrentPolicy($device = false)
    {
        return $this->_getPolicyFromPerms();
    }

    /**
     * Returns the provisioning support for the current request.
     *
     * @param Horde_ActiveSync_Device $device  The device object. @since 2.16.0
     *
     * @return mixed  The value of the provisiong support flag.
     */
    public function getProvisioning(?Horde_ActiveSync_Device $device = null)
    {
        if (!empty($device)) {
            try {
                $hooks = $GLOBALS['injector']->get(Horde_Core_Hooks::class);
                $result = $hooks->callHook('activesync_provisioning_check', 'horde', [$device, $this->_user]);
                if ($result !== -1) {
                    return $result;
                }
            } catch (Horde_Exception_HookNotSet $e) {
            }
        }

        $provisioning = $GLOBALS['injector']
            ->get('Horde_Perms')
            ->getPermissions(
                'horde:activesync:provisioning',
                $this->_user
            );
        return $this->_getPolicyValue('provisioning', $provisioning);

    }

    /**
     * Return settings from the backend for a SETTINGS request.
     *
     * @param array $settings  An array of settings to return. Currently
     *                         supported:
     *  - oof: The out of office message information.
     *     @todo
     *  - userinformation:  UserInformation requests.
     *     - emailaddresses: User's From email addresses.
     *     - primarysmtpaddress: (@deprecated) The SMTP address used for the
     *                           default account. Only supported in EAS >= 14.1
     *                           using accounts.
     *     - status: EAS status code.
     *     - accounts: Array with each entry containing emailaddresses, fullname
     *         for additional identities. The primary address should be the
     *         first in the emailaddresses array.
     *
     * @param stdClass $device  The device to obtain settings for.
     *
     * @return array  The requested settings.
     * @todo H6: return information keyed by the common names given in wbxml
     *           schema for the settings command (use constants) and return
     *           as a Horde_ActiveSync_Message_Oof object.
     */
    public function getSettings(array $settings, $device)
    {
        global $injector, $prefs, $registry;

        $res = [];
        foreach ($settings as $key => $setting) {
            switch ($key) {
                case 'oof':
                    if (!$vacation = $this->_connector->filters_getVacation()) {
                        $res['oof'] = [
                            'status' => Horde_ActiveSync_Request_Settings::STATUS_SUCCESS,
                            'oofstate' =>  Horde_ActiveSync_Request_Settings::OOF_STATE_DISABLED,
                            'oofmsgs' => [],
                        ];
                        break;
                    }
                    $res['oof'] = [
                        'status' => Horde_ActiveSync_Request_Settings::STATUS_SUCCESS,
                        'oofstate' => ($vacation['disabled']
                            ? Horde_ActiveSync_Request_Settings::OOF_STATE_DISABLED
                            : Horde_ActiveSync_Request_Settings::OOF_STATE_ENABLED),
                        'oofmsgs' => [],
                    ];
                    // If we have start/end it's a timebased vacation in EAS-speak.
                    if (!empty($vacation['end']) && !$vacation['disabled']) {
                        $res['oof']['oofstate'] = Horde_ActiveSync_Request_Settings::OOF_STATE_TIMEBASED;
                        $res['oof']['starttime']  = new Horde_Date($vacation['start']);
                        $res['oof']['endtime'] = new Horde_Date($vacation['end']);
                    }
                    // Horde's filter API doesn't support internal/external so
                    // always send as internal since that's what most clients
                    // fall back to as well.
                    $res['oof']['oofmsgs'][] = [
                        'appliesto'    => Horde_ActiveSync_Request_Settings::SETTINGS_APPLIESTOINTERNAL,
                        'replymessage' => $vacation['reason'],
                        'enabled'      => !$vacation['disabled'],
                        'bodytype'     => $setting['bodytype'],
                        'subject'      => $vacation['subject'],
                    ];
                    break;
                case 'userinformation':
                    $identities = $injector
                        ->get(Horde_Core_Factory_Identity::class)
                        ->create($registry->getAuth());
                    $as_ident = $prefs->getValue('activesync_identity');
                    if ($as_ident != 'horde') {
                        $identities->setDefault($prefs->getValue('activesync_identity'));
                    } else {
                        $as_ident = $identities->getDefault();
                    }
                    $default_email = $identities->getValue('from_addr');
                    $email_addresses = [$default_email];
                    $accounts = [];
                    if ($this->_version >= Horde_ActiveSync::VERSION_FOURTEENONE) {
                        $identity = $identities->get();
                        $emails = !empty($identity['alias_addr']) ? $identity['alias_addr'] : [];
                        $emails[] = $identity['from_addr'];
                        $accounts[] = ['fullname' => $identity['fullname'], 'emailaddresses' => array_reverse($emails), 'accountname' => $identity['id']];
                        foreach ($identities as $id => $identity) {
                            if ($id != $as_ident) {
                                $emails = !empty($identity['alias_addr']) ? $identity['alias_addr'] : [];
                                $emails[] = $identity['from_addr'];
                                $accounts[] = ['fullname' => $identity['fullname'], 'emailaddresses' => array_reverse($emails), 'accountname' => $identity['id'], 'id' => $id];
                            }
                        }
                    }
                    $res['userinformation'] = [
                        'emailaddresses' => $email_addresses,
                        'primarysmtpaddress' => $default_email,
                        'status' => Horde_ActiveSync_Request_Settings::STATUS_SUCCESS,
                        'accounts' => $accounts,
                    ];
            }
        }

        return $res;
    }

    /**
     * Set backend settings from a SETTINGS request.
     *
     * @param array $settings   The settings to store. Currently supported:
     *  - oof: (array) The Out of Office message.
     *
     * @param stdClass $device  The device to store settings for.
     *
     * @return array  An array of status responses for each set request. e.g.,:
     *   array('oof' => Horde_ActiveSync_Request_Settings::STATUS_SUCCESS);
     */
    public function setSettings(array $settings, $device)
    {
        $res = [];
        foreach ($settings as $key => $setting) {
            switch ($key) {
                case 'oof':
                    try {
                        $this->_connector->filters_setVacation($setting);
                        $res['oof'] = Horde_ActiveSync_Request_Settings::STATUS_SUCCESS;
                    } catch (Horde_Exception $e) {
                        $res['oof'] = Horde_ActiveSync_Request_Settings::STATUS_ERROR;
                    }
                    break;
            }
        }

        return $res;
    }

    /**
     * Attempt to autodiscover. Autodiscovery happens before the user is
     * authenticated, and ALWAYS uses the user's email address. We have to
     * do our best to translate email address to username. If this fails, the
     * device simply falls back to requiring full user configuration.
     *
     * @param array $params     Optional array of parameters.
     * @param integer $version  The Autodisover protocol version. Defaults to 1.
     *                          @since 2.32.0
     *
     * @return array  Either an array of autodiscover parameters that the
     *                ActiveSync server will use to build the response, or
     *                the raw XML response contained in the raw_xml key.
     */
    public function autoDiscover($params = [], $version = 1)
    {
        $hooks = $GLOBALS['injector']->get(Horde_Core_Hooks::class);
        $url = parse_url((string) Horde::url(null, true));

        if ($version == 2) {
            if (Horde_String::lower($params['protocol']) == 'autodiscoverv1') {
                $params['url'] = $url['scheme'] . '://' . $url['host'] . '/Autodiscover/Autodiscover.xml';
            } elseif (Horde_String::lower($params['protocol']) == 'activesync') {
                $params['url'] = $url['scheme'] . '://' . $url['host'] . '/Microsoft-Server-ActiveSync';
            }
            return $params;
        }

        // Attempt to get a username from the email address.
        $ident = $GLOBALS['injector']
            ->get(Horde_Core_Factory_Identity::class)
            ->create($GLOBALS['registry']->getAuth());
        $params['display_name'] = $ident->getValue('fullname');
        $params['email'] = $ident->getValue('from_addr');
        $params['url'] = $url['scheme'] . '://' . $url['host'] . '/Microsoft-Server-ActiveSync';
        // As of Exchange 2007, this always returns en:en
        $params['culture'] = 'en:en';
        $params['username'] = $this->getUsernameFromEmail($params['email']);
        try {
            $xml = $hooks->callHook('activesync_autodiscover_xml', 'horde', [$params]);
            return ['raw_xml' => $xml];
        } catch (Horde_Exception_HookNotSet $e) {
        }

        // Bring in the host configuration if needed.
        if (!empty($GLOBALS['conf']['activesync']['outlookdiscovery'])) {
            $ol = $GLOBALS['conf']['activesync']['hosts'];
            if (empty($ol['imap']['host'])) {
                unset($ol['imap']);
            } else {
                if (empty($ol['imap']['port'])) {
                    unset($ol['imap']['port']);
                }
            }
            if (empty($ol['pop']['host'])) {
                unset($ol['pop']);
            } else {
                if (empty($ol['pop']['port'])) {
                    unset($ol['pop']['port']);
                }
            }
            $params = array_merge($params, $ol);
        }

        try {
            $params = $hooks->callHook('activesync_autodiscover_parameters', 'horde', [$params]);
        } catch (Horde_Exception_HookNotSet $e) {
        }

        return $params;
    }

    /**
     * Attempt to guess a username based on the email address passed from
     * EAS Autodiscover requests.
     *
     * @param string $email  The email address
     *
     * @return string  The username to use to authenticate to Horde with.
     */
    public function getUsernameFromEmail($email)
    {
        switch ($GLOBALS['conf']['activesync']['autodiscovery']) {
            case 'full':
                return $email;
            case 'user':
                if (strpos($email, '@') !== false) {
                    return substr($email, 0, strpos($email, '@'));
                } else {
                    return $email;
                }
                // no break
            case 'hook':
                try {
                    return $GLOBALS['injector']->get(Horde_Core_Hooks::class)
                        ->callHook('activesync_get_autodiscover_username', 'horde', [$email]);
                } catch (Horde_Exception_HookNotSet $e) {
                    return $email;
                }
            default:
                return $email;
        }
    }

    /**
     * Handle ResolveRecipient requests
     *
     * @param string $type    The type of recipient request. e.g., 'certificate'
     * @param string $search  The email to resolve.
     * @param array $opts     Any options required to perform the resolution.
     *  - maxcerts: (integer)     The maximum number of certificates to return
     *                             as provided by the client.
     *  - maxambiguous: (integer) The maximum number of ambiguous results. If
     *                            set to zero, we MUST have an exact match.
     *  - starttime: (Horde_Date) The start time for the availability window if
     *                            requesting AVAILABILITY.
     *  - endtime: (Horde_Date)   The end of the availability window if
     *                            requesting AVAILABILITY.
     *  - maxsize: (integer)      The maximum size of any pictures.
     *                            DEFAULT: 0 (No limit).
     *  - maxpictures: (integer)  The maximum count of images to return.
     *                            DEFAULT: - (No limit).
     *  - pictures: (boolean)     Return pictures.
     *
     * @return array  An array of results containing any of the following:
     *   - type: (string)  The type of result a GAL entry or personal
     *                     address book entry. A
     *                     Horde_ActiveSync::RESOLVE_RESULT constant.
     *   - displayname: (string)   The display name of the contact.
     *   - emailaddress: (string)  The emailaddress.
     *   - entries: (array)        An array of certificates.
     *   - availability: (string)  A EAS style FB string.
     *   - picture: (Horde_ActiveSync_Message_ResolveRecipientsPicture)
     */
    public function resolveRecipient($type, $search, array $opts = [])
    {
        $return = [];

        if ($type == 'certificate') {
            $results = $this->_connector->resolveRecipient($search, $opts);

            if (count($results) && isset($results[$search])) {
                $gal = $this->_connector->contacts_getGal();
                $picture_count = 0;
                $picture = null;
                foreach ($results[$search] as $result) {
                    if (!empty($opts['pictures'])) {
                        $picture = new Horde_ActiveSync_Message_ResolveRecipientsPicture(
                            ['protocolversion' => $this->_version, 'logger' => $this->_logger]
                        );
                        if (empty($result['photo'])) {
                            $picture->status = Horde_ActiveSync_Status::NO_PICTURE;
                        } elseif (!empty($opts['maxpictures'])
                                  && $picture_count > $opts['maxpictures']) {
                            $picture->status = Horde_ActiveSync_Status::PICTURE_LIMIT_REACHED;
                        } else {
                            $data = $result['photo']['load']['data'];
                            if (!empty($opts['maxsize']) && strlen($data) > $opts['maxsize']) {
                                $picture->status = Horde_ActiveSync_Status::PICTURE_TOO_LARGE;
                            } else {
                                $picture->data = $data;
                                $picture->status = Horde_ActiveSync_Status::PICTURE_SUCCESS;
                                ++$picture_count;
                            }
                        }
                    }
                    $entry = [
                        'displayname' => $result['name'],
                        'emailaddress' => $result['email'],
                        'entries' => !empty($result['smimePublicKey']) ? [$this->_mungeCert($result['smimePublicKey'])] : [],
                        'type' => $result['source'] == $gal ? Horde_ActiveSync::RESOLVE_RESULT_GAL : Horde_ActiveSync::RESOLVE_RESULT_ADDRESSBOOK,
                        'picture' => $picture,
                    ];
                    $return[] = $entry;
                }
            }
        } else {
            $options = [
                'maxcerts' => 0,
                'maxambiguous' => $opts['maxambiguous'],
                'maxsize' => !empty($opts['maxsize']) ? $opts['maxsize'] : null,
                'maxpictures' => !empty($opts['maxpictures']) ? $opts['maxpictures'] : null,
                'pictures' => !empty($opts['pictures']),
            ];
            $entry = current($this->resolveRecipient('certificate', $search, $options));

            // These are empty if we do not have a AVAILABILITY request.
            if ($availability_request = (!empty($opts['starttime']) && !empty($opts['endtime']))) {
                $opts['starttime']->setTimezone(date_default_timezone_get());
                $opts['endtime']->setTimezone(date_default_timezone_get());
            }

            if (!empty($entry)) {
                $fb = $this->_connector->resolveRecipient($search, $opts);
                if ($availability_request) {
                    $fbData = (is_array($fb) && isset($fb[$search])) ? $fb[$search] : null;
                    $entry['availability'] = self::buildFbString($fbData, $opts['starttime'], $opts['endtime']);
                }
                $return[] = $entry;
            }
        }

        return $return;
    }

    /**
     * Build a EAS style FB string. Essentially, each digit represents 1/2 hour.
     * The values are as follows:
     *  0 - Free
     *  1 - Tentative
     *  2 - Busy
     *  3 - OOF
     *  4 - No data available.
     *
     * Though currently we only provide a Free/Busy/Unknown differentiation.
     *
     * @param stdClass $fb  The fb information. An object containing:
     *   - s: The start of the period covered.
     *   - e: The end of the period covered.
     *   - b: An array of busy periods.
     *
     * @param Horde_Date $start  The start of the period requested by the client.
     * @param Horde_Date $end    The end of the period requested by the client.
     *
     * @return string   The EAS freebusy string.
     * @since 2.4.0
     */
    public static function buildFbString($fb, Horde_Date $start, Horde_Date $end)
    {
        if (empty($fb)) {
            return false;
        }

        // Convert all to UTC
        $start->setTimezone('UTC');
        $end->setTimezone('UTC');

        // Calculate total time span (end timestamp in non-inclusive).
        $end_ts = $end->timestamp() - 1;
        $start_ts = $start->timestamp();
        $sec = $end_ts - $start_ts;

        $fb_start = new Horde_Date($fb->s);
        $fb_end = new Horde_Date($fb->e);
        $fb_start->setTimezone('UTC');
        $fb_end->setTimezone('UTC');

        // Number of 30 minute periods.
        $period_cnt = ceil($sec / 1800);

        // Requested range is completely out of the available range.
        if ($start_ts >= $fb_end->timestamp() || $end_ts < $fb_start->timestamp()) {
            return str_repeat('4', $period_cnt);
        }

        // We already know we don't have any busy periods.
        if (empty($fb->b) && $fb_end->timestamp() <= $end_ts) {
            return str_repeat('0', $period_cnt);
        }

        $eas_fb = '';
        // Move $start to the start of the available data.
        while ($start_ts < $fb_start->timestamp() && $start_ts <= $end_ts) {
            $eas_fb .= '4';
            $start_ts += 1800; // 30 minutes
        }
        // The rest is assumed free up to $fb->e
        while ($start_ts <= $fb_end->timestamp() && $start_ts <= $end_ts) {
            $eas_fb .= '0';
            $start_ts += 1800;
        }

        // The remainder is also unavailable
        while ($start_ts <= $end_ts) {
            $eas_fb .= '4';
            $start_ts += 1800;
        }

        // Now put in the busy blocks. Need to convert to UTC here too since
        // all fb data is returned as local tz.
        foreach ($fb->b as $b_start => $b_end) {
            $b_start = new Horde_Date($b_start);
            $b_start->setTimezone('UTC');
            $b_end = new Horde_Date($b_end);
            $b_end->setTimezone('UTC');
            if ($b_start->timestamp() > $end->timestamp()) {
                continue;
            }

            $offset = $b_start->timestamp() - $start->timestamp();
            $duration = ceil(($b_end->timestamp() - $b_start->timestamp()) / 1800);
            if ($offset > 0) {
                $eas_fb = substr_replace($eas_fb, str_repeat('2', $duration), floor($offset / 1800), $duration);
            }
        }

        return $eas_fb;
    }

    /**
     * Handle meeting responses.
     *
     * @param array $response  The response data. Contains:
     *   - requestid: The identifier of the meeting request. Used by the server
     *                to fetch the original meeting request details.
     *   - response:  The user's response to the request. One of the response
     *                code constants.
     *   - folderid:  The collection id that contains the meeting request.
     *   - longid:    (EAS 16) mailbox:uid when responding from a search result.
     *   - instanceid: (EAS 14.1+) Recurring instance UTC timestamp.
     *   - sendresponse: (EAS 16) Optional iTip reply email body/flag.
     *   - proposedstarttime: (EAS 16.1) Optional proposed meeting start time.
     *   - proposedendtime: (EAS 16.1) Optional proposed meeting end time.
     *
     * @return string  The UID of any created calendar entries, otherwise false.
     * @throws Horde_ActiveSync_Exception, Horde_Exception_NotFound
     */
    public function meetingResponse(array $response)
    {
        global $injector;

        if (!empty($response['longid']) && strpos($response['longid'], ':') !== false) {
            [$mailbox, $uid] = explode(':', $response['longid'], 2);
            if ($mailbox !== '' && $uid !== '') {
                if (empty($response['folderid'])) {
                    $response['folderid'] = $mailbox;
                }
                if (empty($response['requestid'])) {
                    $response['requestid'] = $uid;
                }
            }
        }

        if (empty($response['folderid']) || empty($response['requestid'])
            || empty($response['response'])) {
            throw new Horde_ActiveSync_Exception('Invalid meeting response.');
        }

        // First thing we need is to obtain the meeting request.
        $imap_message = $this->_imap->getImapMessage($response['folderid'], $response['requestid']);
        if (empty($imap_message)) {
            throw new Horde_Exception_NotFound();
        }
        $imap_message = $imap_message[$response['requestid']];

        // Find the request
        if (!$part = $imap_message->hasiCalendar()) {
            $this->_logger->err('Unable to find the meeting request.');
            throw new Horde_Exception_NotFound();
        }

        // Parse the vCal
        $vCal = new Horde_Icalendar();
        $data = $part->getContents();
        if (!$vCal->parsevCalendar($data, 'VCALENDAR', $part->getCharset())) {
            throw new Horde_ActiveSync_Exception('Unknown error parsing vCal data.');
        }
        if (!$vEvent = $vCal->findComponent('vEvent')) {
            throw new Horde_ActiveSync_Exception('Unknown error locating vEvent.');
        }

        // EAS 14.1+ may target a single occurrence of a recurring meeting.
        if (!empty($response['instanceid'])
            && $this->_version >= Horde_ActiveSync::VERSION_FOURTEENONE) {
            try {
                new Horde_Date($response['instanceid'], 'UTC');
                $vEvent->setAttribute('RECURRENCE-ID', $response['instanceid']);
            } catch (Horde_Date_Exception $e) {
                $this->_logger->err(sprintf(
                    'Invalid MeetingResponse InstanceId %s: %s',
                    $response['instanceid'],
                    $e->getMessage()
                ));
            }
        }

        $proposedStart = null;
        $proposedEnd = null;
        if ($this->_version >= Horde_ActiveSync::VERSION_SIXTEENONE
            && !empty($response['proposedstarttime'])) {
            try {
                $proposedStart = new Horde_Date($response['proposedstarttime'], 'UTC');
            } catch (Horde_Date_Exception $e) {
                $this->_logger->err(sprintf(
                    'Invalid MeetingResponse ProposedStartTime %s: %s',
                    $response['proposedstarttime'],
                    $e->getMessage()
                ));
            }
        }
        if ($this->_version >= Horde_ActiveSync::VERSION_SIXTEENONE
            && !empty($response['proposedendtime'])) {
            try {
                $proposedEnd = new Horde_Date($response['proposedendtime'], 'UTC');
            } catch (Horde_Date_Exception $e) {
                $this->_logger->err(sprintf(
                    'Invalid MeetingResponse ProposedEndTime %s: %s',
                    $response['proposedendtime'],
                    $e->getMessage()
                ));
            }
        }
        if (!empty($proposedEnd) && empty($proposedStart)) {
            $this->_logger->notice('MeetingResponse ProposedEndTime sent without ProposedStartTime; ignoring proposal.');
            $proposedEnd = null;
        }
        if (!empty($proposedStart)) {
            foreach (['DISALLOW-COUNTER', 'X-MICROSOFT-DISALLOW-COUNTER', 'X-MS-DISALLOW-COUNTER'] as $counterFlag) {
                try {
                    $flagValue = $vEvent->getAttribute($counterFlag);
                } catch (Horde_Icalendar_Exception $e) {
                    continue;
                }
                if (is_string($flagValue)
                    && in_array(strtoupper(trim($flagValue)), ['1', 'TRUE', 'YES'], true)) {
                    $this->_logger->notice(sprintf(
                        'MeetingResponse proposal ignored because %s forbids new time proposals.',
                        $counterFlag
                    ));
                    $proposedStart = null;
                    $proposedEnd = null;
                    break;
                }
            }
        }
        if (!empty($proposedStart) && empty($proposedEnd)) {
            try {
                $origStart = new Horde_Date($vEvent->getAttribute('DTSTART'));
                $origEnd = new Horde_Date($vEvent->getAttribute('DTEND'));
                $proposedEnd = clone $proposedStart;
                $proposedEnd->timestamp = $proposedStart->timestamp
                    + ($origEnd->timestamp - $origStart->timestamp);
            } catch (Horde_Icalendar_Exception $e) {
                $this->_logger->err('Unable to derive proposed end time from meeting request.');
                $proposedEnd = null;
            }
        }

        // Update the vCal so the response will be reflected when imported.
        $ident = $injector->get(Horde_Core_Factory_Identity::class)->create($this->_user);
        //$cn = $ident->getValue('fullname');
        $email = $ident->getValue('from_addr');
        switch ($response['response']) {
            case Horde_ActiveSync_Request_MeetingResponse::RESPONSE_ACCEPTED:
                $itip_response = 'ACCEPTED';
                break;
            case Horde_ActiveSync_Request_MeetingResponse::RESPONSE_TENTATIVE:
                $itip_response = 'TENTATIVE';
                break;
            case Horde_ActiveSync_Request_MeetingResponse::RESPONSE_DECLINED:
                $itip_response = 'DECLINED';
        }
        $vEvent->updateAttendee($email, $itip_response);

        // Create an event from the vEvent.
        // Note we don't use self::changeMessage since we don't want to treat
        // this as an incoming message addition from the PIM. Otherwise, the
        // message may not get synched back to the PIM.
        try {
            $uid = $this->_connector->calendar_import_vevent($vEvent);
        } catch (Horde_Exception $e) {
            $this->_logger->err($e->getMessage());
            throw new Horde_ActiveSync_Exception($e);
        }

        if (!empty($proposedStart) && !empty($proposedEnd)) {
            try {
                $this->_registry->call('calendar/storeAttendeeProposal', [
                    $uid,
                    $email,
                    $proposedStart,
                    $proposedEnd,
                ]);
            } catch (Horde_Exception $e) {
                $this->_logger->warn(sprintf(
                    'Unable to store attendee counter-proposal on calendar (uid=%s, attendee=%s): %s',
                    $uid,
                    $email,
                    $e->getMessage()
                ));
            }
        }

        if (!empty($response['sendresponse']) || !empty($proposedStart)) {
            if (!empty($response['sendresponse']) && $response['sendresponse'] !== true) {
                $comment = $response['sendresponse']->data;
                if ($response['sendresponse']->type == Horde_ActiveSync::BODYPREF_TYPE_HTML) {
                    $comment = Horde_Text_Filter::filter(
                        $comment,
                        'Html2text',
                        ['charset' => 'UTF-8', 'nestingLimit' => 1000]
                    );
                }
            } else {
                $comment = '';
            }
            // Start building the iTip response email.
            try {
                //FIXME: not used
                $organizer = parse_url($vEvent->getAttribute('ORGANIZER'));
                $organizer = $organizer['path'];
            } catch (Horde_Icalendar_Exception $e) {
                $this->_logger->err('Unable to find organizer.');
                throw new Horde_ActiveSync_Exception($e);
            }

            // $ident was created above for the authenticated ActiveSync user.
            if (!$ident->getValue('from_addr')) {
                throw new Horde_ActiveSync_Exception(_('You do not have an email address configured in your Personal Information Preferences.'));
            }
            $resource = new Horde_Itip_Resource_Identity(
                $ident,
                $vEvent->getAttribute('ATTENDEE'),
                (string) $ident->getFromAddress()
            );
            switch ($response['response']) {
                case Horde_ActiveSync_Request_MeetingResponse::RESPONSE_ACCEPTED:
                    $type = new Horde_Itip_Response_Type_Accept($resource, $comment);
                    break;
                case Horde_ActiveSync_Request_MeetingResponse::RESPONSE_DECLINED:
                    $type = new Horde_Itip_Response_Type_Decline($resource, $comment);
                    break;
                case Horde_ActiveSync_Request_MeetingResponse::RESPONSE_TENTATIVE:
                    $type = new Horde_Itip_Response_Type_Tentative($resource, $comment);
                    break;
            }
            $itip = Horde_Itip::factory($vEvent, $resource);
            $itipOptions = new Horde_Core_Itip_Response_Options_Horde('UTF-8', []);
            $mail = $injector->get('Horde_Mail');

            if (!empty($response['sendresponse'])) {
                try {
                    $itip->sendMultiPartResponse($type, $itipOptions, $mail);
                    $this->_logger->meta('Reply sent.');
                } catch (Horde_Itip_Exception $e) {
                    $this->_logger->err(sprintf('Error sending reply: %s.', $e->getMessage()), 'horde.error');
                }
            }

            if (!empty($proposedStart)) {
                try {
                    $itip->sendCounterMultiPartResponse(
                        $type,
                        $itipOptions,
                        $mail,
                        $proposedStart,
                        $proposedEnd
                    );
                    $this->_logger->meta('Counter proposal sent.');
                } catch (Horde_Itip_Exception $e) {
                    $this->_logger->err(sprintf('Error sending counter proposal: %s.', $e->getMessage()), 'horde.error');
                }
            }
        }

        // Delete the original request. EAS Specs require this. Most clients
        // will remove the email from the UI as soon as the response is sent.
        // Failure to remove it from the server will result in an inconsistent
        // sync state.
        try {
            $this->_imap->deleteMessages([$response['requestid']], $response['folderid']);
        } catch (Horde_ActiveSync_Exception $e) {
            $this->_logger->err($e->getMessage());
        }

        return $uid;
    }

    /**
     * Optionally change the supported EAS version per-user via permissions.
     *
     * The global conf['activesync']['version'] acts as default.
     *
     * @param Horde_ActiveSync $server  The ActiveSync server instance.
     */
    public function versionCallback(Horde_ActiveSync $server)
    {
        $credentials = new Horde_ActiveSync_Credentials($server);
        $authUsername = ($credentials->username !== false && $credentials->username !== '')
            ? (string) $credentials->username
            : null;
        if ($authUsername === null) {
            $get = $server->getGetVars();
            if (!empty($get['User'])) {
                $authUsername = (string) $get['User'];
            }
        }
        if ($authUsername === null && !empty($GLOBALS['registry']->getAuth())) {
            $authUsername = (string) $GLOBALS['registry']->getAuth();
        }
        if ($authUsername === null) {
            $authUsername = $this->getUser();
        }
        if (empty($authUsername)) {
            $this->_logger->meta('Cannot resolve ActiveSync username for version override; skipping override.');
            return;
        }

        $username = $this->getUsernameFromEmail($authUsername);
        if (empty($username)) {
            $username = $authUsername;
        }
        $pos = strrpos($username, '\\');
        if ($pos !== false) {
            $username = substr($username, $pos + 1);
        }
        if (empty($username)) {
            $this->_logger->meta('Resolved ActiveSync username is empty after normalization; skipping version override.');
            return;
        }

        $mode = !empty($GLOBALS['conf']['activesync']['version_mode'])
            ? strtolower((string) $GLOBALS['conf']['activesync']['version_mode'])
            : 'user';

        if ($mode === 'device') {
            $allowed = $this->_getDeviceScopedVersionPermission($server, $username);
        } else {
            $perms = $GLOBALS['injector']->get('Horde_Perms');
            if (!$perms->exists('horde:activesync:version')) {
                return;
            }
            $allowed = $perms->getPermissions('horde:activesync:version', $username);
        }

        $resolved = $this->_resolveRestrictedEasVersion(
            $allowed,
            [
                Horde_ActiveSync::VERSION_TWOFIVE,
                Horde_ActiveSync::VERSION_TWELVE,
                Horde_ActiveSync::VERSION_TWELVEONE,
                Horde_ActiveSync::VERSION_FOURTEEN,
                Horde_ActiveSync::VERSION_FOURTEENONE,
                Horde_ActiveSync::VERSION_SIXTEEN,
                Horde_ActiveSync::VERSION_SIXTEENONE,
            ]
        );

        if ($resolved === null) {
            return;
        }

        $server->setSupportedVersion($resolved);
        $this->_logger->meta(sprintf(
            'Restricted EAS version for %s to %s via %s mode.',
            $username,
            $resolved,
            $mode
        ));
    }

    /**
     * Resolve device-scoped EAS version from hooks.
     *
     * Configure with conf['activesync']['version_mode'] = 'device' and implement
     * hooks.php: activesync_device_version($deviceId, $user), returning:
     *  - string: one EAS version (e.g. "16.0")
     *  - array: multiple candidates (restrictive min is selected)
     *  - null/false/''/-1: no override
     *
     * @param Horde_ActiveSync $server  The ActiveSync server.
     * @param string $username          Authenticated Horde username.
     *
     * @return mixed  Hook return value or null if unavailable.
     */
    protected function _getDeviceScopedVersionPermission(Horde_ActiveSync $server, $username)
    {
        $get = $server->getGetVars();
        $deviceId = !empty($get['DeviceId']) ? Horde_String::upper($get['DeviceId']) : null;
        if (empty($deviceId)) {
            return null;
        }

        try {
            return $GLOBALS['injector']->get(Horde_Core_Hooks::class)
                ->callHook('activesync_device_version', 'horde', [$deviceId, $username]);
        } catch (Horde_Exception_HookNotSet $e) {
        }

        return null;
    }

    /**
     * Resolve effective EAS version from permission value(s), restrictive mode.
     *
     * @param mixed $allowed        Scalar or array permission value(s).
     * @param array $supported      Supported versions in ascending order.
     *
     * @return string|null  The resolved version or null if no valid override.
     */
    protected function _resolveRestrictedEasVersion($allowed, array $supported)
    {
        if ($allowed === null || $allowed === false || $allowed === '') {
            return null;
        }

        $supported = array_values(array_filter(array_map('strval', $supported)));
        if (empty($supported)) {
            return null;
        }

        $rank = array_flip($supported);
        $values = is_array($allowed) ? $allowed : [$allowed];
        $candidates = [];
        foreach ($values as $value) {
            $value = trim((string) $value);
            if ($value === '' || !isset($rank[$value])) {
                continue;
            }
            $candidates[$value] = $rank[$value];
        }

        if (empty($candidates)) {
            return null;
        }

        asort($candidates);
        return (string) key($candidates);
    }

    /**
     * Callback method called before new device is created for a user. Allows
     * final check of permissions.
     *
     * @return boolean|integer  True on success (device allowed to be created)
     *                          or error code on failure.
     */
    public function createDeviceCallback(Horde_ActiveSync_Device $device)
    {
        global $injector, $registry;

        $perms = $injector->get('Horde_Perms');

        // Check max_device
        if ($perms->exists('horde:activesync:max_devices')) {
            $max_devices = $this->_getPolicyValue('max_devices', $perms->getPermissions('horde:activesync:max_devices', $registry->getAuth()));
            $state = $injector->get('Horde_ActiveSyncState');
            $devices = $state->listDevices($registry->getAuth());
            if (count($devices) >= $max_devices) {
                $this->_logger->meta(sprintf(
                    'Maximum number of devices of %d reached for %s.',
                    $max_devices,
                    $registry->getAuth()
                ));
                return Horde_ActiveSync_Status::MAXIMUM_DEVICES_REACHED;
            }
        }
        try {
            return $injector->get(Horde_Core_Hooks::class)
                ->callHook('activesync_create_device', 'horde', [$device]);
        } catch (Horde_Exception_HookNotSet $e) {
        }

        return true;
    }

    /**
     * Callback that allows custom policy checking on the device before allowing
     * it to connect. Useful for things like limiting the types of devices
     * that can connect e.g., not allowing iOS devices etc..
     *
     * @param Horde_ActiveSync_Device $device  The device object.
     *
     * @return boolean|integer  True on success (device allowed to be created)
     *                          or error code on failure.
     */
    public function deviceCallback(Horde_ActiveSync_Device $device)
    {
        try {
            return $GLOBALS['injector']->get(Horde_Core_Hooks::class)
                ->callHook('activesync_device_check', 'horde', [$device]);
        } catch (Horde_Exception_HookNotSet $e) {
        }

        return true;
    }

    /**
     * Allow modification of device properties before request processing
     * continues.
     *
     * @param  Horde_ActiveSync_Device $device  The device object.
     *
     * @return Horde_ActiveSync_Device  The possibly modified device object.
     */
    public function modifyDeviceCallback(Horde_ActiveSync_Device $device)
    {
        try {
            $device = $GLOBALS['injector']->get(Horde_Core_Hooks::class)
                ->callHook('activesync_device_modify', 'horde', [$device]);
            if (!($device instanceof Horde_ActiveSync_Device)) {
                $this->_logger->err('activesync_device_modify hook must return device object.');
                throw new Exception();
            }
        } catch (Horde_Exception_HookNotSet $e) {
        }

        return $device;
    }

    /**
     * Request freebusy information from the server
     *
     * @deprecated Will be removed in H6 - this is provided via
     *             self::resolveRecipients().
     */
    public function getFreebusy($user, array $options = [])
    {
        throw new Horde_ActiveSync_Exception('Not supported');
    }

    /**
     * Return the SyncStamp - the value used to determine the end of the current
     * sync range. If the collection backend supports modification sequences,
     * we will use that, otherwise return the current timestamp.
     *
     * @param string $collection  The collection id we are currently requesting.
     * @param integer $last       The last syncstamp, if known. Used to help
     *                            sanity check the state.
     *
     * @return integer|boolean  The SyncStamp or false if an error is encountered.
     * @since 2.6.0
     */
    public function getSyncStamp($collection, $last = null)
    {
        $this->_logger->meta(
            sprintf(
                'Horde_Core_ActiveSync_Driver::getSyncStamp(%s, %d);',
                $collection,
                $last
            )
        );

        // For FolderSync (empty $collection) or Email collections, we don't care.
        if (empty($collection)) {
            return time();
        }

        $parts = $this->_parseFolderId($collection);
        if (is_array($parts)) {
            $class = $parts[self::FOLDER_PART_CLASS];
            $id = $parts[self::FOLDER_PART_ID];
        } else {
            $class = $parts;
            $id = null;
        }

        if (!in_array($class, [Horde_ActiveSync::CLASS_CALENDAR, Horde_ActiveSync::CLASS_NOTES, Horde_ActiveSync::CLASS_CONTACTS, Horde_ActiveSync::CLASS_TASKS])) {
            return time();
        }

        if ($this->_connector->hasFeature('modseq', $this->_classMap[$class])) {
            $modseq = $this->_connector->getHighestModSeq($this->_classMap[$class], $id);
            // Sanity check - if the last syncstamp is higher then the
            // current modification sequence, something is wrong. Could be
            // the history backend just happend to have deleted the most recent
            // entry or (more likely) we are transitioning from using
            // timestamps to using sequences. In this case the difference would
            // be VERY large, so try to detect that.
            if (!empty($last) && (!$modseq || $last > $modseq && (($last - $modseq) > 1000000000))) {
                return false;
            }

            return intval($modseq);
        }

        return time();
    }

    /**
     * Set the currently connected device
     *
     * @param Horde_ActiveSync_Device $device  The device object.
     */
    public function setDevice(Horde_ActiveSync_Device $device)
    {
        parent::setDevice($device);
        // @todo remove is_callable for Horde 6(?)
        if (!empty($this->_imap) && is_callable([$this->_imap, 'setOptions'])) {
            $options = [
                Horde_ActiveSync_Imap_Message::OPTIONS_DECODE_TNEF
                => !$this->_device->hasQuirk(Horde_ActiveSync_Device::QUIRK_SUPPORTS_TNEF),
            ];
            $this->_imap->setOptions($options);
        }
    }

    /**
     * Helper to build a folder object for non-email folders.
     *
     * @param string $id      The folder's server id.
     * @param string $parent  The folder's parent id.
     * @param integer $type   The folder type.
     * @param string $name    The folder description.
     *
     * @return  Horde_ActiveSync_Message_Folder  The folder object.
     */
    protected function _buildNonMailFolder($id, $parent, $type, $name)
    {
        $folder = new Horde_ActiveSync_Message_Folder();
        $folder->_serverid = $id;
        $folder->serverid =  $this->_getFolderUidForBackendId($id, $type);
        $folder->parentid = $parent;
        $folder->type = $type;
        $folder->displayname = $name;

        return $folder;
    }

    /**
     * Stat a backend item, optionally using the cached value if available.
     *
     * @param string  $folderid  The folder id
     * @param string  $id        The message id
     * @param boolean $hint      Use the cached data, if available?
     *
     * @return message stat hash
     */
    protected function _smartStatMessage($folderid, $id, $hint)
    {
        ob_start();
        $this->_logger->meta(
            sprintf(
                'Horde_Core_ActiveSync_Driver::_smartStatMessage(%s, %s)',
                $folderid,
                $id
            )
        );
        $statKey = $folderid . $id;
        $mod = false;

        if ($hint && isset($this->_modCache[$statKey])) {
            $mod = $this->_modCache[$statKey];
        } else {
            try {
                // @TODO Horde 6 - combine into single getActionTimestamp method
                // and pass the folderid.
                // First, see if we are using a multiplexed id.
                switch ($folderid) {
                    case self::APPOINTMENTS_FOLDER_UID:
                        $mod = $this->_connector->calendar_getActionTimestamp($id, 'modify');
                        break;

                    case self::CONTACTS_FOLDER_UID:
                        $mod = $this->_connector->contacts_getActionTimestamp($id, 'modify');
                        break;

                    case self::TASKS_FOLDER_UID:
                        $mod = $this->_connector->tasks_getActionTimestamp($id, 'modify');
                        break;

                    case self::NOTES_FOLDER_UID:
                        $mod = $this->_connector->notes_getActionTimestamp($id, 'modify');
                        break;
                    default:
                        // Not using non-email multiplexed collection.
                        $folder_parts = $this->_parseFolderId($folderid);
                        if (count($folder_parts) == 2) {
                            $folder_class = $folder_parts[self::FOLDER_PART_CLASS];
                            $serverid = $folder_parts[self::FOLDER_PART_ID];
                        } else {
                            $folder_class = false;
                            $serverid = null;
                        }
                        switch ($folder_class) {
                            case Horde_ActiveSync::CLASS_CALENDAR:
                                $mod = $this->_connector->calendar_getActionTimestamp($id, 'modify', $serverid);
                                break;
                            case Horde_ActiveSync::CLASS_CONTACTS:
                                $mod = $this->_connector->contacts_getActionTimestamp($id, 'modify', $serverid);
                                break;
                            case Horde_ActiveSync::CLASS_TASKS:
                                $mod = $this->_connector->tasks_getActionTimestamp($id, 'modify', $serverid);
                                break;
                            case Horde_ActiveSync::CLASS_NOTES:
                                $mod = $this->_connector->notes_getActionTimestamp($id, 'modify', $serverid);
                                break;
                            default:
                                try {
                                    return $this->statMailMessage($folderid, $id);
                                } catch (Horde_ActiveSync_Exception $e) {
                                    $this->_endBuffer();
                                    return false;
                                }

                        }
                }
            } catch (Horde_Exception $e) {
                $this->_logger->err($e->getMessage());
                $this->_endBuffer();
                return ['id' => '', 'mod' => 0, 'flags' => 1];
            }
            $this->_modCache[$statKey] = $mod;
        }

        $message = [];
        $message['id'] = $id;
        $message['mod'] = $mod;
        $message['flags'] = 1;

        $this->_endBuffer();
        return $message;
    }

    /**
      * Return the list of mail server folders.
      *
      * @return array  An array of Horde_ActiveSync_Message_Folder objects.
      */
    protected function _getMailFolders()
    {
        if ($this->_mailFolders === null) {
            if (empty($this->_imap)) {
                $folders = [];
                $folders[] = $this->_buildDummyFolder(self::SPECIAL_INBOX);
                $folders[] = $this->_buildDummyFolder(self::SPECIAL_TRASH);
                $folders[] = $this->_buildDummyFolder(self::SPECIAL_SENT);
                $folders[] = $this->_buildDummyFolder(self::SPECIAL_DRAFTS);
            } else {
                $this->_logger->meta('Polling Horde_Core_ActiveSync_Driver::_getMailFolders()');
                $folders = [];
                try {
                    $imap_folders = $this->_imap->getMailboxes(true);
                } catch (Horde_ActiveSync_Exception $e) {
                    // The IMAP factory already logged the root cause once; do
                    // not re-log the same failure at every layer. Keep a debug
                    // trace and re-throw the original (which preserves the
                    // Horde_ActiveSync_Exception_TemporaryFailure type on a
                    // transient connection failure).
                    $this->_logger->meta(
                        sprintf(
                            'Mail folder list unavailable: %s',
                            $e->getMessage()
                        )
                    );
                    throw $e;
                }

                // Build the folder tree, making sure the lower levels are
                // added first.
                $level = 0;
                $cnt = 0;
                while ($cnt < count($imap_folders)) {
                    foreach ($imap_folders as $id => $folder) {
                        if ($folder['level'] == $level) {
                            try {
                                $folders[] = $this->_getMailFolder((string) $id, $imap_folders, $folder);
                                ++$cnt;
                            } catch (Horde_ActiveSync_Exception $e) {
                                $this->_logger->err(sprintf('Problem retrieving %s mail folder', $id));
                            }
                        }
                    }
                    ++$level;
                }
            }

            // Fake Outbox for broken clients.
            $folders[] = $this->_buildDummyFolder(self::SPECIAL_OUTBOX);

            $this->_mailFolders = $folders;
        }

        return $this->_mailFolders;
    }

    protected function _buildDummyFolder($id)
    {
        $folder = new Horde_ActiveSync_Message_Folder();
        $folder->parentid = '0';
        switch ($id) {
            case self::SPECIAL_TRASH:
                $folder->type = Horde_ActiveSync::FOLDER_TYPE_WASTEBASKET;
                $folder->serverid = $folder->_serverid = 'Trash';
                $folder->displayname = Horde_Core_Translation::t('Trash');
                break;
            case self::SPECIAL_SENT:
                $folder->type = Horde_ActiveSync::FOLDER_TYPE_SENTMAIL;
                $folder->serverid = $folder->_serverid = 'Sent';
                $folder->displayname = Horde_Core_Translation::t('Sent');
                break;
            case self::SPECIAL_INBOX:
                $folder->type = Horde_ActiveSync::FOLDER_TYPE_INBOX;
                $folder->serverid = $folder->_serverid = 'INBOX';
                $folder->displayname = Horde_Core_Translation::t('Inbox');
                break;
            case self::SPECIAL_DRAFTS:
                $folder->type = Horde_ActiveSync::FOLDER_TYPE_DRAFTS;
                $folder->serverid = $folder->_serverid = 'DRAFTS';
                $folder->displayname = Horde_Core_Translation::t('Drafts');
                break;
            case self::SPECIAL_OUTBOX:
                $folder->type = Horde_ActiveSync::FOLDER_TYPE_OUTBOX;
                $folder->serverid = $folder->_serverid = 'OUTBOX';
                $folder->displayname = Horde_Core_Translation::t('Outbox');
                break;
        }

        return $folder;
    }

    /**
     * Return a folder object representing an email folder. Attempt to detect
     * special folders appropriately.
     *
     * @param string $sid   The server name.
     * @param array $fl     The complete folder list.
     * @param array $f      An array describing the folder.
     *
     * @return Horde_ActiveSync_Message_Folder
     */
    protected function _getMailFolder($sid, array $fl, array $f)
    {
        $folder = new Horde_ActiveSync_Message_Folder();
        $folder->_serverid = $sid;
        $folder->parentid = '0';
        $folder->displayname = $f['label'];

        // Check for nested folders. $fl will NEVER contain containers so we
        // can assume that any entry in $fl is an actual mailbox. EAS does
        // not support containers so we only do this if the parent is an
        // actual mailbox.
        if ($f['level'] != 0) {
            $parts = explode($f['d'], $sid);
            $displayname = array_pop($parts);
            if (!empty($fl[implode($f['d'], $parts)])) {
                $folder->parentid = $this->_getFolderUidForBackendId(implode($f['d'], $parts), Horde_ActiveSync::FOLDER_TYPE_USER_MAIL);
                $folder->_parentid = implode($f['d'], $parts);
                $folder->displayname = $displayname;
            }
        }

        if (strcasecmp($sid, 'INBOX') === 0) {
            $folder->type = Horde_ActiveSync::FOLDER_TYPE_INBOX;
            $folder->serverid = $this->_getFolderUidForBackendId($sid, $folder->type);
            return $folder;
        }

        try {
            $specialFolders = $this->_imap->getSpecialMailboxes();
        } catch (Horde_ActiveSync_Exception $e) {
            $this->_logger->err(
                sprintf(
                    'Problem retrieving special folders: %s',
                    $e->getMessage()
                )
            );
            throw $e;
        }

        // Check for known, supported special folders.
        foreach ($specialFolders as $key => $value) {
            if (!is_array($value)) {
                $value = [$value];
            }
            foreach ($value as $mailbox) {
                if (!is_null($mailbox)) {
                    switch ($key) {
                        case self::SPECIAL_SENT:
                            if ($sid == $mailbox->value) {
                                $folder->type = Horde_ActiveSync::FOLDER_TYPE_SENTMAIL;
                                $folder->serverid = $this->_getFolderUidForBackendId($sid, $folder->type);
                                return $folder;
                            }
                            break;
                        case self::SPECIAL_TRASH:
                            if ($sid == $mailbox->value) {
                                $folder->type = Horde_ActiveSync::FOLDER_TYPE_WASTEBASKET;
                                $folder->serverid = $this->_getFolderUidForBackendId($sid, $folder->type);
                                return $folder;
                            }
                            break;

                        case self::SPECIAL_DRAFTS:
                            if ($sid == $mailbox->value) {
                                $folder->type = Horde_ActiveSync::FOLDER_TYPE_DRAFTS;
                                $folder->serverid = $this->_getFolderUidForBackendId($sid, $folder->type);
                                return $folder;
                            }
                            break;
                    }
                }
            }
        }

        // Not a known folder, set it to user mail.
        $folder->type = Horde_ActiveSync::FOLDER_TYPE_USER_MAIL;
        $folder->serverid = $this->_getFolderUidForBackendId($sid, $folder->type);

        return $folder;
    }

    /**
     * Perform a search of the email store.
     *
     * @param array $query          A query array. @see self::getSearchResults()
     * @param array $options        The search options (currently ignored).
     * @param bool  $deepTraversal  If true, traverse sub-folders of the target mailbox.
     *
     * @return array|null           An array of search results or null on error
     *
     * @see self::getSearchResults()
     */
    protected function _searchMailbox(array $query, array $options, bool $deepTraversal): ?array
    {
        return $this->_imap->queryMailbox($query, $options, $deepTraversal);
    }

    /**
     * Perform a search of the Global Address Book.
     *
     * @param array $query          A query array. @see self::getSearchResults()
     * @param array $options        The search options (partially supported).
     * @param bool  $deepTraversal  If true, traverse sub folders (currently ignored)
     *
     * @return array|null           An array of search results or null on error
     *
     * @see self::getSearchResults()
     */
    protected function _searchGal(array $query, array $options, bool $deepTraversal): ?array
    {
        // If no perms to the GAL, return zero results.
        $perms = $GLOBALS['injector']->get('Horde_Perms');
        if ($perms->exists('horde:activesync:no_gal')
            && $perms->getPermissions('horde:activesync:no_gal', $this->_user)) {
            return null;
        }

        try {
            $rows = $this->_connector->contacts_search(
                $query,
                [ 'pictures' => !empty($options[Horde_ActiveSync_Request_Search::SEARCH_PICTURE]) ]
            );
        } catch (Horde_ActiveSync_Exception $e) {
            $this->_logger->err($e);
            return null;
        }

        $rows = array_pop($rows) ?? [];

        $this->_logger->meta(sprintf('Horde_Core_ActiveSync_Driver::_searchGal() found %d matches.', count($rows)));

        $picture_count = 0;
        $return = [];
        foreach ($rows as $row) {
            // Explicitly disallow returning contact groups since EAS clients
            // only expect a SINGLE email address to be returned. Returning
            // multiple email addresses, or the group syntax will cause most
            // clients to silently throw out all but the first email address in
            // the list, or will completely fail to send the message altogether.
            if (($row['__type'] ?? '') !== 'Object') {
                continue;
            }

            $entry = [
                Horde_ActiveSync::GAL_ALIAS        => $row['alias']      ?? '',
                Horde_ActiveSync::GAL_DISPLAYNAME  => $row['name']       ?? '',
                Horde_ActiveSync::GAL_EMAILADDRESS => $row['email']      ?? '',
                Horde_ActiveSync::GAL_FIRSTNAME    => $row['firstname']  ?? '',
                Horde_ActiveSync::GAL_LASTNAME     => $row['lastname']   ?? '',
                Horde_ActiveSync::GAL_COMPANY      => $row['company']    ?? '',
                Horde_ActiveSync::GAL_HOMEPHONE    => $row['homePhone']  ?? '',
                Horde_ActiveSync::GAL_PHONE        => $row['workPhone']  ?? '',
                Horde_ActiveSync::GAL_MOBILEPHONE  => $row['cellPhone']  ?? '',
                Horde_ActiveSync::GAL_TITLE        => $row['title']      ?? '',
                Horde_ActiveSync::GAL_OFFICE       => $row['office']     ?? '',
            ];

            if (!empty($options[Horde_ActiveSync_Request_Search::SEARCH_PICTURE])) {
                $picture = Horde_ActiveSync::messageFactory('GalPicture');
                if (empty($row['photo'])) {
                    $picture->status = Horde_ActiveSync_Status::NO_PICTURE;
                } elseif (!empty($options[Horde_ActiveSync_Request_Search::SEARCH_MAXPICTURES])
                          && $picture_count > $options[Horde_ActiveSync_Request_Search::SEARCH_MAXPICTURES]) {
                    $picture->status = Horde_ActiveSync_Status::PICTURE_LIMIT_REACHED;
                } else {
                    $data = $row['photo']['load']['data'];
                    if (!empty($options[Horde_ActiveSync_Request_Search::SEARCH_MAXSIZE])
                        && strlen($data) > $options[Horde_ActiveSync_Request_Search::SEARCH_MAXSIZE]) {
                        $picture->status = Horde_ActiveSync_Status::PICTURE_TOO_LARGE;
                    } else {
                        $picture->data = base64_encode($data);
                        $picture->status = Horde_ActiveSync_Status::PICTURE_SUCCESS;
                        ++$picture_count;
                    }
                }
                $entry[Horde_ActiveSync::GAL_PICTURE] = $picture;
            }
            $return[] = $entry;
        }

        return $return;
    }

    /**
     * Apply FILTERTYPE_INCOMPLETETASKS to a task changeset.
     *
     * Completed tasks are removed from add/modify lists; completed modifies
     * become soft deletes so the client drops them from the filtered view.
     *
     * @param array  $changes    A changes hash with add/modify/delete/soft keys.
     * @param string $server_id  The backend tasklist id, if not multiplexed.
     *
     * @return array  The filtered changes hash.
     */
    protected function _filterIncompleteTaskChanges(array $changes, $server_id)
    {
        foreach (['add', 'modify'] as $type) {
            if (empty($changes[$type])) {
                continue;
            }

            foreach ($changes[$type] as $idx => $uid) {
                if (!$this->_connector->tasks_isComplete($uid, $server_id)) {
                    continue;
                }

                if ($type === 'modify') {
                    $changes['soft'][] = $uid;
                }
                unset($changes[$type][$idx]);
            }

            $changes[$type] = array_values($changes[$type]);
        }

        if (!isset($changes['soft'])) {
            $changes['soft'] = [];
        }

        return $changes;
    }

    /**
     * End output buffering, log any unexpected output.
     *
     */
    protected function _endBuffer()
    {
        if ($output = ob_get_clean()) {
            $this->_logger->err('Unexpected output: ' . $output);
        }
    }

    /**
     * Turn an exception raised by a PIM backend while importing a client
     * change into the changeMessage() failure result.
     *
     * A backend that rejected the client's data (InvalidDataThrowable, e.g.
     * an attribute over its configured length) is reported as STATUS_INVALID:
     * the item itself is unacceptable and the client must not resend it on
     * every Sync. Any other failure stays a generic server error (false),
     * which the client may retry.
     *
     * @param Horde_Exception $e  The backend exception.
     * @param string $folderid    The folder the change was addressed to.
     * @param string|null $id     The server id of the changed item, null for
     *                            an addition.
     *
     * @return array|boolean  @see self::changeMessage()
     */
    protected function _importFailure(Horde_Exception $e, $folderid, $id)
    {
        $this->_endBuffer();
        if ($e instanceof InvalidDataThrowable) {
            $this->_logger->warn(sprintf(
                'Rejected client change for %s in folder %s: %s',
                $id ?: 'new item',
                $folderid,
                $e->getMessage()
            ));
            return ['error' => Horde_ActiveSync_Request_Sync::STATUS_INVALID];
        }
        $this->_logger->err($e->getMessage());
        return false;
    }

    /**
     * Removes the beginning/ending delimiters from the certificate.
     *
     * @param string $cert  The certificate text.
     *
     * @return string  The certificate text, with delimiters removed.
     */
    protected function _mungeCert($cert)
    {
        $cert = str_replace('-----BEGIN CERTIFICATE-----', '', $cert);
        $cert = str_replace('-----END CERTIFICATE-----', '', $cert);
        $cert = str_replace("\r\n", '', $cert);

        return $cert;
    }

    /**
     * Return a policy array suitable for transforming into either wbxml or xml
     * to send to the device in the provision response.
     *
     * @param boolean $deviceinfo  EAS 14.1 DEVICESETTINGS sent with PROVISION.
     *
     * @return array
     */
    protected function _getPolicyFromPerms($deviceinfo = false)
    {
        $prefix = 'horde:activesync:provisioning:';
        $policy = [];
        $perms = $GLOBALS['injector']->get('Horde_Perms');
        if (!$perms->exists('horde:activesync:provisioning')) {
            return $policy;
        }

        $policies = new Horde_ActiveSync_Policies(null, $this->_version);
        $properties = $policies->getAvailablePolicies();
        foreach ($properties as $property) {
            if ($perms->exists($prefix . $property)) {
                $p = $perms->getPermissions($prefix . $property, $this->_user);
                $policy[$property] = $this->_getPolicyValue($property, $p);
            }
        }

        return $policy;
    }

    protected function _getPolicyValue($policy, $allowed)
    {
        if (is_array($allowed)) {
            switch ($policy) {
                case 'activesync':
                case 'max_devices':
                case Horde_ActiveSync_Policies::POLICY_ATC:
                case Horde_ActiveSync_Policies::POLICY_PIN:
                case Horde_ActiveSync_Policies::POLICY_COMPLEXITY:
                case Horde_ActiveSync_Policies::POLICY_MAXFAILEDATTEMPTS:
                case Horde_ActiveSync_Policies::POLICY_CODEFREQ:
                case Horde_ActiveSync_Policies::POLICY_AEFVALUE:
                case Horde_ActiveSync_Policies::POLICY_MAXATCSIZE:
                case Horde_ActiveSync_Policies::POLICY_ALLOW_SDCARD:
                case Horde_ActiveSync_Policies::POLICY_ALLOW_CAMERA:
                case Horde_ActiveSync_Policies::POLICY_ALLOW_SMS:
                case Horde_ActiveSync_Policies::POLICY_ALLOW_WIFI:
                case Horde_ActiveSync_Policies::POLICY_ALLOW_BLUETOOTH:
                case Horde_ActiveSync_Policies::POLICY_ALLOW_POPIMAP:
                case Horde_ActiveSync_Policies::POLICY_ALLOW_BROWSER:
                case Horde_ActiveSync_Policies::POLICY_ALLOW_HTML:
                case Horde_ActiveSync_Policies::POLICY_MAX_EMAIL_AGE:
                case Horde_ActiveSync_Policies::POLICY_DEVICE_ENCRYPTION:
                case Horde_ActiveSync_Policies::POLICY_ENCRYPTION:
                    $allowed = max($allowed);
                    break;
                case Horde_ActiveSync_Policies::POLICY_MINLENGTH:
                case Horde_ActiveSync_Policies::POLICY_ROAMING_NOPUSH:
                    $allowed = min($allowed);
                    break;
                case 'provisioning':
                    if (array_search('false', $allowed) !== false) {
                        $allowed = Horde_ActiveSync::PROVISIONING_NONE;
                    } elseif (array_search('allow', $allowed) !== false) {
                        $allowed = Horde_ActiveSync::PROVISIONING_LOOSE;
                    } elseif (array_search('true', $allowed) !== false) {
                        $allowed = Horde_ActiveSync::PROVISIONING_FORCE;
                    }
                    break;
            }
        }

        return $allowed;
    }

    /**
     * Return the current user's From/Reply_To address.
     *
     * @return string  A RFC822 valid email string.
     */
    protected function _getIdentityFromAddress()
    {
        global $prefs;

        $ident = $GLOBALS['injector']
            ->get(Horde_Core_Factory_Identity::class)
            ->create($this->_user);

        $as_ident = $prefs->getValue('activesync_identity');
        $name = $ident->getValue('fullname', $as_ident == 'horde' ? $prefs->getValue('default_identity') : $prefs->getValue('activesync_identity'));
        $from_addr = $ident->getValue('from_addr', $as_ident == 'horde' ? $prefs->getValue('default_identity') : $prefs->getValue('activesync_identity'));
        $rfc822 = new Horde_Mail_Rfc822_Address($from_addr);
        $rfc822->personal = $name;

        return $rfc822->encoded;
    }

    /**
     * Get verb changes from the maillog.
     *
     * @param Horde_ActiveSync_Folder_Imap $folder  The folder to search.
     * @param integer $ts                           The timestamp to start from.
     *
     * @return Horde_ActiveSync_Folder_Imap  The folder object, with any changes
     *                                       added accordingly.
     */
    protected function _getMaillogChanges(Horde_ActiveSync_Folder_Imap $folder, $ts)
    {
        if ($ts == 0) {
            // For initial sync we don't need to poll for these changes since
            // when we send the new message, we poll the maillog for last verb
            // anyway.
            return $folder;
        }

        $changes = $this->_connector->mail_getMaillogChanges($ts);
        $flags = [];
        $s_changes = [];
        foreach ($changes as $mid) {
            try {
                $uid = $this->_imap->getUidFromMid($mid, $folder);
            } catch (Horde_Exception_NotFound $e) {
                continue;
            } catch (Horde_ActiveSync_Exception $e) {
                $this->_logger->err($e->getMessage());
                continue;
            }
            $s_changes[] = $uid;
            $verb = $this->_getLastVerb($mid);
            if (!empty($verb)) {
                switch ($verb['action']) {
                    case 'reply':
                    case 'reply_list':
                        $flags[$uid] = [Horde_ActiveSync::CHANGE_REPLY_STATE => $verb['ts']];
                        break;
                    case 'reply_all':
                        $flags[$uid] = [Horde_ActiveSync::CHANGE_REPLYALL_STATE => $verb['ts']];
                        break;
                    case 'forward':
                        $flags[$uid] = [Horde_ActiveSync::CHANGE_FORWARD_STATE => $verb['ts']];
                }
            }
        }
        if (!empty($s_changes)) {
            $folder->setChanges($s_changes, $flags);
        }

        return $folder;
    }

    /**
     * Return the last verb executed for the specified Message-ID.
     *
     * @param string $mid  The Message-ID.
     *
     * @return array  The most recent history log entry array for $mid.
     */
    protected function _getLastVerb($mid)
    {
        if (!array_key_exists($mid, $this->_verbs)) {
            $log = $this->_connector->mail_getMaillog($mid);
            $last = [];
            foreach ($log as $entry) {
                if (empty($last) || $last['ts'] < $entry['ts']) {
                    $last = $entry;
                }
            }
            $this->_verbs[$mid] = $last;
        }
        $this->_logger->meta(sprintf('Fetching verb for %s.', $mid));

        return $this->_verbs[$mid];
    }

}
