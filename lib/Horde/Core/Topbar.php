<?php

/**
 * Copyright 2010-2026 Horde LLC (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @category  Horde
 * @copyright 2010-2017 Horde LLC
 * @license   http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package   Core
 */

use Horde\Core\Config\ConfigLoader;
use Horde\Core\Horde;

/**
 * Generates the Horde topbar.
 *
 * @author    Michael Slusarz <slusarz@horde.org>
 * @author    Jan Schneider <jan@horde.org>
 * @category  Horde
 * @copyright 2010-2017 Horde LLC
 * @license   http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package   Core
 */
class Horde_Core_Topbar
{
    /**
     * Has the tree been generated?
     *
     * @var Horde_Tree_Base
     */
    protected $_generated = false;

    /**
     * A tree object for the main menu.
     *
     * @var Horde_Tree_Renderer_Base
     */
    protected $_tree;

    /**
     * Constructor.
     */
    public function __construct($treeRenderer, $rendererParams)
    {
        /* Set up the tree. */
        $this->_tree = $GLOBALS['injector']
            ->get(Horde_Core_Factory_Tree::class)
            ->create('horde_menu', $treeRenderer, $rendererParams);
    }

    /**
     * Generates the topbar tree object.
     *
     * @return Horde_Tree_Renderer_Base  The topbar tree object.
     */
    public function getTree()
    {
        if ($this->_generated) {
            return $this->_tree;
        }

        global $injector, $prefs, $registry;

        $current = $registry->getApp();
        $isAdmin = $registry->isAdmin();
        $menu = [];

        foreach ($registry->listApps(['active', 'admin', 'noadmin', 'heading', 'link', 'notoolbar', 'topbar'], true, null) as $app => $params) {
            /* Check if the current user has permisson to see this application,
             * and if the application is active. Headings are visible to
             * everyone (but get filtered out later if they have no
             * children). Administrators always see all applications except
             * those marked 'inactive'. */
            if (($app != 'horde')
                 && (in_array($params['status'], ['heading', 'link'])
                  || (in_array($params['status'], ['active', 'admin', 'noadmin', 'topbar'])
                  && !($isAdmin && ($params['status'] == 'noadmin'))
                  && !(!$isAdmin && ($params['status'] == 'admin'))
                  && $registry->hasPermission((!empty($params['app']) ? $params['app'] : $app), Horde_Perms::SHOW)))) {
                /* Resolve the display name now, while the owning app and its
                 * status are still known. Application names live in the
                 * owning app's gettext domain; headings/links keep the legacy
                 * _() behaviour since they have no dedicated app domain. */
                if (strlen((string) ($params['name'] ?? ''))) {
                    $params['name'] = in_array($params['status'], ['heading', 'link'])
                        ? _($params['name'])
                        : $this->_appName($registry, $app, $params['name']);
                }
                $menu[$app] = $params;
            }
        }

        do {
            $children = [];
            foreach ($menu as $params) {
                if (isset($params['menu_parent'])) {
                    $children[$params['menu_parent']] = true;
                }
            }

            $found = false;
            foreach (array_keys($menu) as $key) {
                if (($menu[$key]['status'] == 'heading')
                    && empty($children[$key])) {
                    unset($menu[$key]);
                    $found = true;
                }
            }
        } while ($found);

        /* Add the administration menu if the user is an admin or has any
         * admin permissions. */
        $perms = $injector->get('Horde_Perms');
        $admin_item_count = 0;
        try {
            foreach ($registry->callByPackage('horde', 'admin_list') as $method => $val) {
                if ($isAdmin
                    || $perms->hasPermission('horde:administration:' . $method, $registry->getAuth(), Horde_Perms::SHOW)) {
                    ++$admin_item_count;
                    $menu['administration_' . $method] = [
                        'icon' => $val['icon'],
                        'menu_parent' => 'administration',
                        'name' => Horde::stripAccessKey($val['name']),
                        'status' => 'active',
                        'url' => Horde::url($registry->applicationWebPath($val['link'], 'horde')),
                    ];
                }
            }
        } catch (Horde_Exception $e) {
        }

        if ($admin_item_count) {
            $menu['administration'] = [
                'name' => Horde_Core_Translation::t('Administration'),
                'status' => 'heading',
                'menu_parent' => 'settings',
            ];
        }

        $menu['settings'] = [
            'class' => 'horde-settings horde-icon-settings',
            'name' => '',
            'noarrow' => true,
            'status' => 'active',
        ];

        /* Add preferences. */
        if ($registry->showService('prefs')
            && !($prefs instanceof Horde_Prefs_Session)) {
            $menu['prefs'] = [
                'icon' => Horde_Themes::img('prefs.png'),
                'menu_parent' => 'settings',
                'name' => Horde_Core_Translation::t('Preferences'),
                'status' => 'active',
                'url' => $registry->getServiceLink('prefs', $current),
            ];

            /* Get a list of configurable applications. */
            $prefs_apps = $registry->listApps(
                ['active', $isAdmin ? 'admin' : 'noadmin'],
                true,
                Horde_Perms::READ
            );

            if (!empty($prefs_apps['horde'])) {
                $menu['prefs_' . 'horde'] = [
                    'icon' => $registry->get('icon', 'horde'),
                    'menu_parent' => 'prefs',
                    'name' => Horde_Core_Translation::t('Global Preferences'),
                    'status' => 'active',
                    'url' => $registry->getServiceLink('prefs', 'horde'),
                ];
                unset($prefs_apps['horde']);
            }

            /* Resolve each app's name via its own gettext domain before
             * sorting; the comparator only sees values, not the app key, and
             * _() would resolve against whatever default domain happens to be
             * active at this point in the request. */
            foreach ($prefs_apps as $app => &$params) {
                if (strlen((string) ($params['name'] ?? ''))) {
                    $params['name'] = $this->_appName($registry, $app, $params['name']);
                }
            }
            unset($params);

            uasort($prefs_apps, [$this, '_sortByName']);
            foreach ($prefs_apps as $app => $params) {
                $menu['prefs_' . $app] = [
                    'icon' => $registry->get('icon', $app),
                    'menu_parent' => 'prefs',
                    'name' => $params['name'],
                    'status' => 'active',
                    'url' => $registry->getServiceLink('prefs', $app),
                ];
            }
        }

        /* Add notification log. */
        $menu['growlerlog'] = [
            'icon' => 'info.png',
            'menu_parent' => 'settings',
            'name' => Horde_Core_Translation::t('Toggle Alerts Log'),
            'status' => 'active',
            'url' => 'javascript:void(HordeCore.Growler.toggleLog());',
        ];

        /* Add connected accounts link. */
        if ($registry->getAuth()
            && $injector->get(ConfigLoader::class)->load('horde')
                ->get('oauth_login.show_connected_accounts', true)) {
            $menu['connected_accounts'] = [
                'menu_parent' => 'settings',
                'name' => Horde_Core_Translation::t('Connected Accounts'),
                'status' => 'active',
                'url' => rtrim($registry->get('webroot', 'horde'), '/') . '/settings/oauth/',
            ];
        }

        /* Add problem link. */
        if ($registry->showService('problem')
            && ($problem_link = $registry->getServiceLink('problem', $current))) {
            $menu['problem_' . $current] = [
                'icon' => 'problem.png',
                'menu_parent' => 'settings',
                'name' => Horde_Core_Translation::t('Problem'),
                'status' => 'active',
                'url' => $problem_link,
            ];
        }

        /* Add help link. */
        if ($registry->showService('help')
            && ($help_link = $registry->getServiceLink('help', $current))) {
            $menu['help_' . $current] = [
                'icon' => 'help_index.png',
                'menu_parent' => 'settings',
                'name' => Horde_Core_Translation::t('Help'),
                'onclick' => Horde::popupJs((string) $help_link, ['urlencode' => true]) . 'return false;',
                'status' => 'active',
                'target' => 'help',
                'url' => $help_link,
            ];
        }

        foreach ($menu as $app => $params) {
            switch ($params['status']) {
                case 'topbar':
                    try {
                        $registry->callAppMethod(
                            $params['app'],
                            'topbarCreate',
                            [
                                'args' => [
                                    $this->_tree,
                                    empty($params['menu_parent']) ? null : $params['menu_parent'],
                                    $params['topbar_params'] ?? [],
                                ],
                            ]
                        );
                    } catch (Horde_Exception_PushApp $e) {
                        // Ignore
                    } catch (Horde_Exception $e) {
                        Horde::log($e);
                    } catch (Throwable $e) {
                        Horde::log($e);
                    }
                    break;

                default:
                    try {
                        /* Names were already resolved against their owning
                         * app's gettext domain when the menu was built (see
                         * above); Core-owned entries are translated at
                         * creation time. Use the value as-is. */
                        $name = (string) ($params['name'] ?? '');

                        /* Headings have no webroot; they're just containers for other
                         * menu items. */
                        if (isset($params['url'])) {
                            $url = $params['url'];
                        } elseif (($params['status'] == 'heading')
                                  || !isset($params['webroot'])) {
                            $url = '';
                        } else {
                            $url = Horde::url($registry->getInitialPage($app), false, ['app' => $app]);
                        }

                        $this->_tree->addNode([
                            'id' => $app,
                            'parent' => empty($params['menu_parent']) ? null : $params['menu_parent'],
                            'label' => $name,
                            'expanded' => false,
                            'params' => [
                                'icon' => strval(($params['icon']
                                                  ?? $registry->get('icon', $app))),
                                'class' => $params['class']
                                    ?? ($app == $current
                                       ? 'horde-point-center-active'
                                       : 'horde-point-center'),
                                'noarrow' => !empty($params['noarrow']),
                                'onclick' => $params['onclick']
                                    ?? null,
                                'target' => $params['target']
                                    ?? null,
                                'url' => $url,
                                'active' => ($app == $current),
                            ],
                        ]);
                    } catch (Throwable $e) {
                        Horde::log($e);
                    }
            }
        }

        $this->_generated = true;

        return $this->_tree;
    }

    /**
     * Get the hash ID for the tree object.
     *
     * @return string  Hash ID.
     */
    public function getHash()
    {
        return hash('md5', serialize($this->getTree()));
    }

    /**
     * Helper method for uasort to sort applications by name.
     *
     * @param string $a
     * @param string $a
     *
     * @return integer
     */
    protected function _sortByName($a, $b)
    {
        return \Horde\Util\Collation::compare((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
    }

    /**
     * Translate an application's display name using that application's own
     * gettext domain.
     *
     * The registry stores raw (untranslated) msgids for application names:
     * the user's locale may not have been loaded when registry.php was
     * parsed, and the translations live in each app's own catalog, not in
     * Core. Plain _() resolves against the currently active default domain,
     * which may belong to a different app by this point in the request, so
     * non-current apps would fall back to the raw English name.
     *
     * dgettext() resolves against an explicit domain, but only if that domain
     * has been bound this request; an app that was never pushed has no
     * binding, and dgettext() would then return the raw msgid. Bind it here
     * before resolving. dgettext() does not change the active domain, so no
     * save/restore of textdomain() is required.
     *
     * @param Horde_Registry $registry  The registry (for the app fileroot).
     * @param string $app               The app whose domain owns the name.
     * @param string $name              The raw application name (msgid).
     *
     * @return string  The translated name (or $name if no catalog entry).
     */
    protected function _appName(Horde_Registry $registry, $app, $name)
    {
        if (!strlen((string) $name)) {
            return '';
        }

        bindtextdomain($app, $registry->get('fileroot', $app) . '/locale');
        if (function_exists('bind_textdomain_codeset')) {
            bind_textdomain_codeset($app, 'UTF-8');
        }

        return dgettext($app, (string) $name);
    }

}
