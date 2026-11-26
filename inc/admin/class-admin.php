<?php
if (!defined('ABSPATH')) {
    exit;
}

class NextSafar_Admin {

    public function init() {
        add_filter('show_admin_bar', '__return_false');
        add_action('load-index.php', array($this, 'redirect_default_dashboard'));
        add_action('admin_menu', array($this, 'register_admin_menu'), 1);
        add_action('admin_menu', array($this, 'register_media_page'));
        add_action('admin_menu', array($this, 'register_updates_page'));

        add_action('admin_head', array($this, 'inject_styles'), 9999);
        add_action('admin_footer', array($this, 'inject_sidebar_and_topbar_js'), 999);
        add_filter('admin_title', array($this, 'fix_admin_title'), 10, 2);
        add_action('wp_ajax_nextsafar_global_search', array($this, 'ajax_global_search'));
        add_action('wp_ajax_nextsafar_add_term_ajax', array($this, 'ajax_add_term'));
        add_action('admin_init', array($this, 'maybe_create_fulltext_index'), 5);
        add_action('admin_init', array($this, 'yoast_ajax_proxy'), 1);
        add_action('current_screen', array($this, 'enable_screen_options'));
        add_filter('set-screen-option', array($this, 'save_screen_option'), 10, 3);

        // 🆕 AJAX برای Screen Options
        add_action('wp_ajax_nextsafar_get_screen_options', array($this, 'ajax_get_screen_options'));
        add_action('wp_ajax_nextsafar_save_dashboard_widgets', array($this, 'ajax_save_dashboard_widgets'));
        add_action('wp_ajax_nextsafar_save_dashboard_widgets', array($this, 'ajax_save_dashboard_widgets'));
        add_action('wp_ajax_nextsafar_save_screen_option', array($this, 'ajax_save_screen_option'));
        add_action('wp_ajax_nextsafar_save_editor_options', array($this, 'ajax_save_editor_options')); // 🆕
        add_action('current_screen', array($this, 'set_page_title_for_hidden_pages'));
    }

    /* =========================================================
     *  Page Title & Detection Helpers
     * ========================================================= */

    public function set_page_title_for_hidden_pages() {
        global $title, $plugin_page;

        if (empty($title) && !empty($plugin_page) && strpos($plugin_page, 'nextsafar') !== false) {
            $titles = array(
                'nextsafar-admin'         => 'داشبورد',
                'nextsafar-post-editor'   => 'ویرایشگر',
                'nextsafar-cpt'           => 'محتوا',
                'nextsafar-cpt-taxonomy'  => 'دسته‌بندی',
                'nextsafar-media'         => 'رسانه',
                'nextsafar-categories'    => 'دسته‌بندی‌ها',
                'nextsafar-posts'         => 'نوشته‌ها',
                'nextsafar-pages'         => 'برگه‌ها',
                'nextsafar-updates'       => 'بروزرسانی‌ها',
                'nextsafar-wp-wrapper'    => 'صفحه وردپرس',
                // ✅ اضافه شده: صفحات news و post-generator
                'nextsafar-news'          => 'اخبار',
                'nextsafar-news-manual'   => 'تولید دستی خبر',
                'nextsafar-news-filter'   => 'فیلترهای خبری',
                'nextsafar-news-settings' => 'تنظیمات اخبار',
                'nextsafar-post-generator'=> 'تولید پست',
                'nextsafar-pg-settings'   => 'تنظیمات تولید پست',
            );
            $title = isset($titles[$plugin_page]) ? $titles[$plugin_page] : 'پنل مدیریت';
        }
    }

    private function is_iframe() {
        return isset($_GET['nextsafar_iframe']);
    }

    private function is_nextsafar_page() {
        if (isset($_GET['page'])) {
            $page = sanitize_key($_GET['page']);
            
            $pages_with_layout = array(
                'nextsafar-admin',
                'nextsafar-cpt',
                'nextsafar-cpt-taxonomy',
                'nextsafar-media',
                'nextsafar-updates',
                'nextsafar-posts',
                'nextsafar-pages',
                'nextsafar-categories',
                'nextsafar-wp-wrapper',
                'nextsafar-post-editor',
                'nextsafar-role-access',
                // ✅ صفحات news و post-generator
                'nextsafar-news',
                'nextsafar-news-manual',
                'nextsafar-news-filter',
                'nextsafar-news-settings',
                'nextsafar-post-generator',
                'nextsafar-pg-settings',
            );
            
            return in_array($page, $pages_with_layout, true);
        }
        return false;
    }

    private function is_post_editor_page() {
        $request_uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
        $script_name = basename(parse_url($request_uri, PHP_URL_PATH));
        
        if (in_array($script_name, array('post.php', 'post-new.php'), true)) {
            return true;
        }
        
        $php_self = isset($_SERVER['PHP_SELF']) ? basename($_SERVER['PHP_SELF']) : '';
        if (in_array($php_self, array('post.php', 'post-new.php'), true)) {
            return true;
        }
        
        global $pagenow;
        if (isset($pagenow) && in_array($pagenow, array('post.php', 'post-new.php'), true)) {
            return true;
        }
        
        return false;
    }

    private function is_custom_nextsafar_view() {
        if (isset($_GET['page'])) {
            $page = sanitize_key($_GET['page']);
            
            // فقط صفحاتی که خودشان sidebar.php و header.php را include می‌کنند
            $custom_layout_pages = array(
                'nextsafar-admin',
                'nextsafar-cpt',
                'nextsafar-cpt-taxonomy',
                'nextsafar-media',
                'nextsafar-updates',
                'nextsafar-posts',
                'nextsafar-pages',
                'nextsafar-categories',
                'nextsafar-wp-wrapper',
                'nextsafar-post-editor',
                'nextsafar-role-access',
                // ❌ این صفحات نباید اینجا باشند - sidebar inject می‌شود
            );
            
            return in_array($page, $custom_layout_pages, true);
        }
        return false;
    }
    
    /* =========================================================
     *  Admin Menu Registration
     * ========================================================= */

    public function register_admin_menu() {
        add_menu_page(
            'NextSafar',
            'NextSafar',
            'edit_posts',
            'nextsafar-admin',
            array($this, 'render_admin_page'),
            'dashicons-admin-site',
            2
        );

        add_submenu_page(
            null,
            'CPT Listing',
            'CPT Listing',
            'edit_posts',
            'nextsafar-cpt',
            array($this, 'render_cpt_page')
        );

        add_submenu_page(
            null,
            'CPT Taxonomy',
            'CPT Taxonomy',
            'manage_categories',
            'nextsafar-cpt-taxonomy',
            array($this, 'render_cpt_taxonomy_page')
        );

        add_submenu_page(
            null,
            'Post Editor',
            'Post Editor',
            'edit_posts',
            'nextsafar-post-editor',
            array($this, 'render_post_editor_page')
        );
    }

    public function register_media_page() {
        add_submenu_page(
            'nextsafar-admin',
            'Media',
            'Media',
            'upload_files',
            'nextsafar-media',
            array($this, 'render_media_page')
        );
    }

    public function register_updates_page() {
        add_submenu_page(
            'nextsafar-admin',
            'Updates',
            'Updates',
            'update_core',
            'nextsafar-updates',
            array($this, 'render_updates_page')
        );
    }

    /* =========================================================
     *  Page Render Methods
     * ========================================================= */

    public function redirect_default_dashboard() {
        if (!isset($_GET['page'])) {
            wp_safe_redirect(admin_url('admin.php?page=nextsafar-admin'));
            exit;
        }
    }

    public function render_admin_page() {
        if (!current_user_can('edit_posts')) {
            wp_die('شما اجازه دسترسی به این صفحه را ندارید.', 'خطای دسترسی', array('response' => 403));
        }
        $this->safe_require('views/admin/dashboard.php');
    }

    public function render_cpt_page() {
        $content_manager = nextsafar()->content_manager;
        if (!$content_manager || !method_exists($content_manager, 'render_content_page_dynamic')) {
            wp_die('Content manager not available.', 'خطا', array('response' => 500));
        }
        $content_manager->render_content_page_dynamic();
    }

    public function render_cpt_taxonomy_page() {
        $this->safe_require('views/admin/pages/cpt-taxonomy.php');
    }

    public function render_post_editor_page() {
        $this->safe_require('views/admin/pages/post-editor.php');
    }

    public function render_media_page() {
        if (!current_user_can('upload_files')) {
            wp_die('شما اجازه دسترسی به این صفحه را ندارید.', 'خطای دسترسی', array('response' => 403));
        }
        $this->safe_require('views/admin/pages/media.php');
    }

    public function render_updates_page() {
        if (!current_user_can('update_core')) {
            wp_die('شما اجازه دسترسی به این صفحه را ندارید.', 'خطای دسترسی', array('response' => 403));
        }
        $this->safe_require('views/admin/pages/updates.php');
    }

    private function safe_require($relative_path) {
        $paths = array(
            NEXTSAFAR_PATH . $relative_path,
            NEXTSAFAR_ADMIN_PATH . $relative_path,
            NEXTSAFAR_PATH . 'inc/admin/' . $relative_path,
        );

        foreach ($paths as $path) {
            if (file_exists($path)) {
                require $path;
                return;
            }
        }

        wp_die(
            'فایل view پیدا نشد: ' . esc_html($relative_path) .
            '<br><small>مسیرهای بررسی شده: ' . esc_html(implode(' | ', $paths)) . '</small>',
            'خطای سیستم',
            array('response' => 500)
        );
    }

    /* =========================================================
     *  Admin Title
     * ========================================================= */

    public function fix_admin_title($admin_title, $title) {
        if (!$this->is_nextsafar_page() && !isset($_GET['nextsafar_iframe'])) {
            return $admin_title ?: '';
        }

        $page = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
        $site_name = get_bloginfo('name') ?: 'سایت';

        $titles = array(
            'nextsafar-admin'        => 'داشبورد',
            'nextsafar-post-editor'  => 'ویرایشگر',
            'nextsafar-cpt'          => 'محتوا',
            'nextsafar-cpt-taxonomy' => 'دسته‌بندی',
            'nextsafar-media'        => 'رسانه',
            'nextsafar-categories'   => 'دسته‌بندی‌ها',
            'nextsafar-posts'        => 'نوشته‌ها',
            'nextsafar-pages'        => 'برگه‌ها',
            'nextsafar-updates'      => 'بروزرسانی‌ها',
            'nextsafar-wp-wrapper'   => 'صفحه وردپرس',
            // ✅ اضافه شده
            'nextsafar-news'         => 'اخبار',
            'nextsafar-news-manual'  => 'تولید دستی خبر',
            'nextsafar-news-filter'  => 'فیلترهای خبری',
            'nextsafar-news-settings'=> 'تنظیمات اخبار',
            'nextsafar-post-generator'=> 'تولید پست',
            'nextsafar-pg-settings'  => 'تنظیمات تولید پست',
        );

        $page_title = $titles[$page] ?? 'پنل مدیریت';

        // CPT
        if ('nextsafar-cpt' === $page && isset($_GET['post_type'])) {
            $pt_obj = get_post_type_object(sanitize_key($_GET['post_type']));
            if ($pt_obj && !empty($pt_obj->labels->name)) {
                $page_title = $pt_obj->labels->name;
            }
        }
        // Taxonomy
        elseif ('nextsafar-cpt-taxonomy' === $page && isset($_GET['taxonomy'])) {
            $tax_obj = get_taxonomy(sanitize_key($_GET['taxonomy']));
            if ($tax_obj && !empty($tax_obj->labels->name)) {
                $page_title = $tax_obj->labels->name;
            }
        }
        // Post Editor
        elseif ('nextsafar-post-editor' === $page && isset($_GET['post_type'])) {
            $pt_obj = get_post_type_object(sanitize_key($_GET['post_type']));
            if ($pt_obj && !empty($pt_obj->labels->singular_name)) {
                $action = isset($_GET['action']) ? sanitize_key($_GET['action']) : 'add';
                $is_edit = ('edit' === $action && isset($_GET['post']));
                $page_title = $is_edit
                    ? 'ویرایش ' . $pt_obj->labels->singular_name
                    : 'افزودن ' . $pt_obj->labels->singular_name;
            }
        }

        // Taxonomy صفحات native
        global $pagenow;
        if (in_array($pagenow, array('edit-tags.php', 'term.php'), true)) {
            $taxonomy = isset($_GET['taxonomy']) ? sanitize_key($_GET['taxonomy']) : '';
            if (!empty($taxonomy) && taxonomy_exists($taxonomy)) {
                $tax_obj = get_taxonomy($taxonomy);
                if ($tax_obj && !empty($tax_obj->labels->name)) {
                    $page_title = $tax_obj->labels->name;
                    if ('term.php' === $pagenow && !empty($tax_obj->labels->singular_name)) {
                        $page_title = 'ویرایش ' . $tax_obj->labels->singular_name;
                    }
                }
            }
        }

        if (empty($page_title)) {
            $page_title = 'پنل مدیریت';
        }

        return trim($page_title) . ' — ' . $site_name;
    }

    /* =========================================================
     *  Styles & JS Injection
     * ========================================================= */

    public function inject_styles() {
        if ($this->is_iframe()) {
            $this->print_iframe_styles();
            return;
        }
        
        if ($this->is_custom_nextsafar_view()) {
            $this->print_nextsafar_page_styles();
            return;
        }
        
        $this->print_wp_page_styles();
    }

    private function print_iframe_styles() {
        ?>
        <style>
            #wpadminbar, #adminmenumain, #adminmenuback, #adminmenuwrap, #adminmenu,
            #wpfooter, #screen-meta-links, #screen-meta, #contextual-help-link,
            #contextual-help-wrap {
                display: none !important;
                visibility: hidden !important;
            }
            html, body {
                margin: 0 !important;
                padding: 0 !important;
                background: #f5f7fb !important;
            }
            html { margin-top: 0 !important; }
            #wpcontent {
                margin: 0 !important;
                margin-left: 0 !important;
                padding: 20px !important;
            }
            #wpbody, #wpbody-content { margin: 0 !important; padding: 0 !important; }
            #wpwrap { height: auto !important; }
            .wrap { margin: 0 !important; padding: 0 !important; max-width: 100% !important; }
            h1.wp-heading-inline, .wrap h1 {
                margin-top: 0 !important;
                color: #111827 !important;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important;
            }
            .wp-list-table {
                border-radius: 8px !important;
                overflow: hidden !important;
                box-shadow: 0 1px 2px rgba(0,0,0,0.04) !important;
            }
            .button-primary { background: #2563eb !important; border-color: #2563eb !important; }
            .button-primary:hover { background: #1d4ed8 !important; border-color: #1d4ed8 !important; }
            a { color: #2563eb !important; }
            a:hover { color: #1d4ed8 !important; }
            body.nav-menus-php #wpcontent { margin-left: 0 !important; margin-right: 0 !important; }
            body.nav-menus-php #post-body.columns-2 { margin-right: 0 !important; }
            body.nav-menus-php #nav-menu-header { padding: 10px 15px !important; }
            body.nav-menus-php .menu-edit { margin: 0 !important; }
            body.nav-menus-php #menu-management { margin-top: 0 !important; }
            body.themes-php .wrap { padding: 20px !important; }
            body.themes-php .theme-browser .theme { margin-right: 16px !important; }
            @media screen and (max-width: 782px) {
                #wpcontent { padding: 10px !important; }
            }
        </style>
        <?php
    }

    private function print_nextsafar_page_styles() {
        ?>
        <style>
            html { margin-top: 0 !important; }
            #wpadminbar { display: none !important; }
            #adminmenumain, #adminmenuback, #adminmenuwrap { display: none !important; }
            #wpcontent { margin: 0 !important; padding: 0 !important; }
            #wpbody, #wpbody-content { margin: 0 !important; padding: 0 !important; }
            #wpfooter { display: none !important; }
        </style>
        <?php
    }

    private function print_wp_page_styles() {
        ?>
        <style>
        /* ═══════════════════════════════════════════════════════════
        🎯 استایل‌های صفحات استاندارد وردپرس با سایدبار و تاپبار NextSafar
        ═══════════════════════════════════════════════════════════ */
        html { margin-top: 0 !important; }
        
        #wpadminbar { display: none !important; }
        #adminmenumain, #adminmenuback, #adminmenuwrap, #adminmenu {
            display: none !important;
        }
        
        body:not(.iframe) #wpcontent {
            margin-left: 0 !important;
            margin-right: 256px !important;
            padding: 0 !important;
        }
        
        body:not(.iframe) #wpbody {
            margin: 0 !important;
            padding: 0 !important;
            padding-top: 82px !important;
        }
        
        #wpbody-content {
            margin: 0 !important;
            padding: 0 !important;
            padding-bottom: 40px !important;
        }
        
        #wpfooter { display: none !important; }
        
        #nextsafar-injected-sidebar {
            position: fixed;
            top: 0;
            right: 0;
            bottom: 0;
            width: 256px;
            z-index: 99999;
        }
        
        #nextsafar-injected-topbar {
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            right: 256px !important;
            height: var(--ns-topbar-height, 62px) !important;
            z-index: 99998 !important;
            background: #fff;
            border-bottom: 1px solid #e5e7eb;
        }
        
        #nextsafar-injected-sidebar .nextsafar-nav-item:hover {
            color: var(--ns-primary-dark) !important;
        }
        
        #nextsafar-injected-sidebar .nextsafar-submenu-item:hover {
            color: var(--ns-primary-dark) !important;
        }
        
        @media (max-width: 900px) {
            body:not(.iframe) #wpcontent { margin-right: 0 !important; }
            #nextsafar-injected-topbar { right: 0 !important; left: 0 !important; }
            #nextsafar-injected-sidebar {
                transform: translateX(100%);
                transition: transform 0.25s ease;
            }
            #nextsafar-injected-sidebar.open {
                transform: translateX(0);
            }
        }
        </style>
        <?php
    }

    /* =========================================================
     *  Sidebar & Topbar Injection
     * ========================================================= */

    public function inject_sidebar_and_topbar_js() {
        // در iframe اجرا نشود
        if ($this->is_iframe()) return;
        
        // فقط در صفحات ادمین اجرا شود
        if (!is_admin()) return;
        
        // فقط در صفحات سفارشی NextSafar (که خودشان سایدبار را include کرده‌اند) از inject خودداری کن
        if ($this->is_custom_nextsafar_view()) {
            return;
        }
        
        // مسیر فایل‌های layout
        $sidebar_path = NEXTSAFAR_PATH . 'inc/admin/layout/sidebar.php';
        $topbar_path  = NEXTSAFAR_PATH . 'inc/admin/layout/header.php';
            
        if (!file_exists($sidebar_path) || !file_exists($topbar_path)) {
            error_log('[NextSafar] Layout files not found');
            return;
        }
        
        // Capture sidebar HTML
        ob_start();
        try {
            require $sidebar_path;
            $sidebar_html = ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            $sidebar_html = '';
            error_log('[NextSafar] Sidebar error: ' . $e->getMessage());
        }
        
        // Capture topbar HTML
        ob_start();
        try {
            require $topbar_path;
            $topbar_html = ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            $topbar_html = '';
            error_log('[NextSafar] Topbar error: ' . $e->getMessage());
        }
        
        if (empty($sidebar_html) && empty($topbar_html)) {
            return;
        }
        
        ?>
        <script id="nextsafar-inject-ui">
        (function() {
            'use strict';
            
            if (document.getElementById('nextsafar-injected-sidebar')) {
                return;
            }
            
            <?php if (!empty($sidebar_html)): ?>
            var sidebarDiv = document.createElement('div');
            sidebarDiv.id = 'nextsafar-injected-sidebar';
            sidebarDiv.innerHTML = <?php echo wp_json_encode($sidebar_html); ?>;
            document.body.insertBefore(sidebarDiv, document.body.firstChild);
            <?php endif; ?>
            
            <?php if (!empty($topbar_html)): ?>
            var topbarDiv = document.createElement('div');
            topbarDiv.id = 'nextsafar-injected-topbar';
            topbarDiv.innerHTML = <?php echo wp_json_encode($topbar_html); ?>;
            document.body.insertBefore(topbarDiv, document.body.firstChild);
            <?php endif; ?>
            
            if (typeof initNextsafarSubmenu === 'function') {
                initNextsafarSubmenu();
            }
            
            var navItems = document.querySelectorAll('#nextsafar-injected-sidebar .nextsafar-nav-parent');
            navItems.forEach(function(item) {
                item.addEventListener('mouseenter', function() {
                    var submenu = this.querySelector('.nextsafar-submenu');
                    if (submenu) {
                        submenu.style.maxHeight = '500px';
                        submenu.classList.add('open');
                    }
                });
                item.addEventListener('mouseleave', function() {
                    var submenu = this.querySelector('.nextsafar-submenu');
                    if (submenu && !this.classList.contains('has-active-child')) {
                        submenu.style.maxHeight = '0';
                        submenu.classList.remove('open');
                    }
                });
            });
        })();
        </script>
        <?php
    }

    /* =========================================================
     *  AJAX Handlers
     * ========================================================= */

    public function ajax_global_search() {
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => 'Permission denied.'), 403);
        }
        if (empty($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'nextsafar_dashboard_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed.'), 403);
        }

        $user_id = get_current_user_id();
        $rate_limit_key = 'nextsafar_search_rate_' . $user_id;
        $request_count = (int) get_transient($rate_limit_key);
        if ($request_count >= 120) {
            wp_send_json_error(array('message' => 'Too many requests. Please wait a moment.'), 429);
        }
        set_transient($rate_limit_key, $request_count + 1, MINUTE_IN_SECONDS);

        $query = isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '';
        // ✅ mb_strlen برای فارسی (strlen بایتی است)
        if (mb_strlen($query) < 2) {
            wp_send_json_success(array('results' => array()));
        }

        $cache_key = 'nextsafar_search_' . md5($query . '|' . $user_id);
        $cached = get_transient($cache_key);
        if (false !== $cached) {
            wp_send_json_success(array('results' => $cached, 'cached' => true));
        }

        $max_per_type = 3;
        $type_labels  = $this->search_type_labels();

        $results = $this->search_with_fulltext($query, $max_per_type, $type_labels);
        if (empty($results)) {
            $results = $this->search_with_like($query, $max_per_type, $type_labels);
        }

        $results = array_slice($results, 0, 15);
        set_transient($cache_key, $results, 15 * MINUTE_IN_SECONDS);
        wp_send_json_success(array('results' => $results));
    }

    private function search_with_fulltext($query, $max_per_type, $type_labels) {
        // ✅ بدون SHOW INDEX در هر درخواست (کش ۱ ساعته + static)
        if (!$this->has_fulltext_index()) {
            return array();
        }

        // ✅ escape مخصوص BOOLEAN MODE (نه esc_like)
        $ft_query = $this->build_fulltext_query($query);
        if ('' === $ft_query) {
            return array();
        }

        global $wpdb;
        $post_types   = $this->get_search_post_types();
        $placeholders = implode(',', array_fill(0, count($post_types), '%s'));
        $limit        = $max_per_type * count($post_types);
        $params       = array_merge($post_types, array($ft_query, $ft_query, $limit));

        $posts = $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_title, post_type,
                    MATCH(post_title) AGAINST(%s IN BOOLEAN MODE) AS relevance
             FROM {$wpdb->posts}
             WHERE post_type IN ($placeholders)
               AND post_status IN ('publish', 'draft', 'pending')
               AND MATCH(post_title) AGAINST(%s IN BOOLEAN MODE)
             ORDER BY relevance DESC
             LIMIT %d",
            ...$params
        ));

        $results = array();
        if (!empty($posts)) {
            foreach ($posts as $post) {
                if (count($results) >= $max_per_type * 2) break;
                if (!current_user_can('edit_post', $post->ID)) continue;
                $results[] = array(
                    'type'       => $post->post_type,
                    'type_label' => $type_labels[$post->post_type] ?? ucfirst($post->post_type),
                    'title'      => $post->post_title,
                    'url'        => get_edit_post_link($post->ID, 'raw'),
                );
            }
        }
        return $results;
    }

    private function search_with_like($query, $max_per_type, $type_labels) {
        global $wpdb;
        $results = array();

        $like_query   = '%' . $wpdb->esc_like($query) . '%';
        $post_types   = $this->get_search_post_types();
        $placeholders = implode(',', array_fill(0, count($post_types), '%s'));
        $limit_posts  = $max_per_type * count($post_types);
        $params       = array_merge($post_types, array($like_query, $limit_posts));

        $posts = $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_title, post_type
             FROM {$wpdb->posts}
             WHERE post_type IN ($placeholders)
               AND post_status IN ('publish', 'draft', 'pending')
               AND post_title LIKE %s
             ORDER BY post_modified DESC
             LIMIT %d",
            ...$params
        ));

        if (!empty($posts)) {
            foreach ($posts as $post) {
                if (count($results) >= $max_per_type * 2) break;
                if (!current_user_can('edit_post', $post->ID)) continue;
                $results[] = array(
                    'type'       => $post->post_type,
                    'type_label' => $type_labels[$post->post_type] ?? ucfirst($post->post_type),
                    'title'      => $post->post_title,
                    'url'        => get_edit_post_link($post->ID, 'raw'),
                );
            }
        }

        $attachments = $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_title
             FROM {$wpdb->posts}
             WHERE post_type = 'attachment' AND post_status = 'inherit' AND post_title LIKE %s
             ORDER BY post_modified DESC
             LIMIT %d",
            $like_query,
            $max_per_type
        ));
        if (!empty($attachments)) {
            foreach ($attachments as $attachment) {
                $results[] = array(
                    'type'       => 'attachment',
                    'type_label' => 'رسانه',
                    'title'      => $attachment->post_title,
                    'url'        => admin_url('admin.php?page=nextsafar-media'),
                );
            }
        }

        $categories = $wpdb->get_results($wpdb->prepare(
            "SELECT t.term_id, t.name
             FROM {$wpdb->terms} t
             INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
             WHERE tt.taxonomy = 'category' AND t.name LIKE %s
             LIMIT %d",
            $like_query,
            $max_per_type
        ));
        if (!empty($categories)) {
            foreach ($categories as $cat) {
                $results[] = array(
                    'type'       => 'category',
                    'type_label' => 'دسته‌بندی',
                    'title'      => $cat->name,
                    'url'        => admin_url('admin.php?page=nextsafar-categories'),
                );
            }
        }

        if (current_user_can('list_users')) {
            $users = $wpdb->get_results($wpdb->prepare(
                "SELECT ID, display_name, user_email
                 FROM {$wpdb->users}
                 WHERE user_login LIKE %s OR user_email LIKE %s OR display_name LIKE %s
                 LIMIT %d",
                $like_query, $like_query, $like_query, $max_per_type
            ));
            if (!empty($users)) {
                foreach ($users as $user) {
                    $results[] = array(
                        'type'       => 'user',
                        'type_label' => 'کاربر',
                        'title'      => $user->display_name . ' (' . $user->user_email . ')',
                        'url'        => admin_url('user-edit.php?user_id=' . $user->ID),
                    );
                }
            }
        }

        return $results;
    }

    public static function create_fulltext_index() {
        global $wpdb;
        $index_name = 'post_title_fulltext';
        $exists = $wpdb->get_var("SHOW INDEX FROM {$wpdb->posts} WHERE Key_name = '{$index_name}'");
        if (!$exists) {
            $suppress = $wpdb->suppress_errors(true);
            $wpdb->query("ALTER TABLE {$wpdb->posts} ADD FULLTEXT INDEX {$index_name} (post_title)");
            $wpdb->suppress_errors($suppress);
        }
        delete_transient('nextsafar_ft_index_exists');
        delete_option('nextsafar_ft_index_state');
    }

    public function maybe_create_fulltext_index() {
        if (!current_user_can('manage_options')) {
            return;
        }
        if (false !== get_option('nextsafar_ft_index_state', false)) {
            return; // قبلاً تلاش شده
        }
        if ( ! nextsafar_acquire_lock( 'ft_index', 300 ) ) {
            return;
        }

        global $wpdb;
        $index_name = 'post_title_fulltext';
        $exists = (bool) $wpdb->get_var("SHOW INDEX FROM {$wpdb->posts} WHERE Key_name = '{$index_name}'");

        if ($exists) {
            update_option('nextsafar_ft_index_state', 'exists');
            delete_transient('nextsafar_ft_index_exists');
            nextsafar_release_lock('ft_index');
            return;
        }

        $rows = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts}");
        if ($rows > 150000) {
            update_option('nextsafar_ft_index_state', 'skipped_large_table');
            nextsafar_release_lock('ft_index');
            return;
        }

        $suppress = $wpdb->suppress_errors(true);
        $result   = $wpdb->query("ALTER TABLE {$wpdb->posts} ADD FULLTEXT INDEX {$index_name} (post_title)");
        $wpdb->suppress_errors($suppress);

        update_option('nextsafar_ft_index_state', (false !== $result) ? 'created' : 'failed');
        delete_transient('nextsafar_ft_index_exists');
        nextsafar_release_lock('ft_index');
    }

    private function has_fulltext_index() {
        static $has = null;
        if (null !== $has) {
            return $has;
        }
        $cached = get_transient('nextsafar_ft_index_exists');
        if (false !== $cached) {
            $has = (bool) $cached;
            return $has;
        }
        global $wpdb;
        $exists = (bool) $wpdb->get_var("SHOW INDEX FROM {$wpdb->posts} WHERE Key_name = 'post_title_fulltext'");
        set_transient('nextsafar_ft_index_exists', $exists ? 1 : 0, HOUR_IN_SECONDS);
        $has = $exists;
        return $has;
    }

    private function build_fulltext_query($query) {
        $clean = preg_replace('/[+\-><()~*"@]+/u', ' ', $query);
        $clean = trim(preg_replace('/\s+/u', ' ', (string) $clean));
        if ('' === $clean) {
            return '';
        }
        $words = array_slice(explode(' ', $clean), 0, 6);
        $terms = array();
        foreach ($words as $w) {
            if (mb_strlen($w) < 2) {
                continue;
            }
            $terms[] = $w . '*';
        }
        return implode(' ', $terms);
    }

    private function get_search_post_types() {
        $types = array('post', 'page');
        foreach (array('hotel', 'destination', 'restaurant', 'airport', 'hospital', 'visa', 'travelguide', 'travelnews', 'tour') as $pt) {
            if (post_type_exists($pt)) {
                $types[] = $pt;
            }
        }
        return $types;
    }

    private function search_type_labels() {
        return array(
            'post'        => 'مقاله',
            'page'        => 'برگه',
            'hotel'       => 'هتل',
            'destination' => 'مقصد',
            'restaurant'  => 'رستوران',
            'airport'     => 'فرودگاه',
            'hospital'    => 'بیمارستان',
            'visa'        => 'ویزا',
            'travelguide' => 'راهنمای سفر',
            'travelnews'  => 'خبر',
            'attachment'  => 'رسانه',
            'category'    => 'دسته‌بندی',
            'user'        => 'کاربر',
        );
    }

    public function ajax_add_term() {
        if (!current_user_can('manage_categories')) {
            wp_send_json_error(array('message' => 'Permission denied.'), 403);
        }
        if (empty($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'nextsafar_post_editor')) {
            wp_send_json_error(array('message' => 'Security check failed.'), 403);
        }

        $taxonomy = isset($_POST['taxonomy']) ? sanitize_key($_POST['taxonomy']) : '';
        $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';

        if (empty($taxonomy) || !taxonomy_exists($taxonomy)) {
            wp_send_json_error(array('message' => 'Invalid taxonomy.'), 400);
        }
        if (empty($name)) {
            wp_send_json_error(array('message' => 'Name is required.'), 400);
        }

        $result = wp_insert_term($name, $taxonomy);
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()), 500);
        }

        wp_send_json_success(array(
            'term_id' => $result['term_id'],
            'message' => 'دسته‌بندی با موفقیت اضافه شد.',
        ));
    }

    public function yoast_ajax_proxy() {
        $action = isset($_REQUEST['action']) ? sanitize_key($_REQUEST['action']) : '';
        if (strpos($action, 'wpseo') !== 0 && strpos($action, 'yoast') !== 0) {
            return;
        }

        global $pagenow, $current_screen;
        $post_id = isset($_REQUEST['post_id']) ? absint($_REQUEST['post_id']) : 0;
        $post_type = isset($_REQUEST['post_type']) ? sanitize_key($_REQUEST['post_type']) : 'post';

        $pagenow = ($post_id > 0) ? 'post.php' : 'post-new.php';
        $current_screen = WP_Screen::get($post_type);
        set_current_screen($post_type);

        if ($post_id > 0) {
            $post_obj = get_post($post_id);
            if ($post_obj) {
                $GLOBALS['post'] = $post_obj;
                setup_postdata($post_obj);
            }
        }
    }

    /* =========================================================
     *  Screen Options
     * ========================================================= */

    public function enable_screen_options() {
        $screen = get_current_screen();
        if (!$screen) return;
        if (strpos($screen->id, 'nextsafar') === false) return;

        $list_pages = array(
            'nextsafar-admin_page_nextsafar-posts',
            'nextsafar-admin_page_nextsafar-pages',
            'nextsafar-admin_page_nextsafar-media',
            'nextsafar-admin_page_nextsafar-categories',
        );

        $is_list_page = in_array($screen->id, $list_pages, true)
            || strpos($screen->id, 'nextsafar-cpt') !== false;

        if (!$is_list_page) {
            return;
        }

        add_screen_option('per_page', array(
            'label'   => __('تعداد در هر صفحه', 'nextsafar-admin'),
            'default' => 20,
            'option'  => 'nextsafar_items_per_page',
        ));

        wp_enqueue_script('common');
        wp_enqueue_script('wp-ajax-response');
    }

    /**
     * 🆕 وایت‌لیست گزینه‌های «تعداد در هر صفحه»
     * شامل لیست‌های NextSafar و لیست‌های native وردپرس
     */
    private function get_per_page_option_defaults($option) {
        $static = array(
            'nextsafar_items_per_page' => array('default' => 20,  'min' => 5, 'max' => 200),
            'upload_per_page'          => array('default' => 20,  'min' => 5, 'max' => 200),
            'users_per_page'           => array('default' => 20,  'min' => 5, 'max' => 200),
            'edit_comments_per_page'   => array('default' => 20,  'min' => 5, 'max' => 200),
            'plugins_per_page'         => array('default' => 999, 'min' => 5, 'max' => 999),
        );

        if (isset($static[$option])) {
            return $static[$option];
        }

        // لیست‌های native وردپرس: edit_{post_type}_per_page و edit_{taxonomy}_per_page
        if (preg_match('/^edit_([a-z0-9_]+)_per_page$/', $option, $m)) {
            if (post_type_exists($m[1]) || taxonomy_exists($m[1])) {
                return array('default' => 20, 'min' => 5, 'max' => 200);
            }
        }

        return null;
    }

    public function save_screen_option($status, $option, $value) {
        $defaults = $this->get_per_page_option_defaults($option);
        if ($defaults) {
            $value = absint($value);
            return max($defaults['min'], min($defaults['max'], $value));
        }
        return $status;
    }

    public function ajax_save_screen_option() {
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => 'Permission denied'));
        }
        if (empty($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'nextsafar_dashboard_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed'));
        }

        $option   = isset($_POST['option']) ? sanitize_key($_POST['option']) : '';
        $defaults = $this->get_per_page_option_defaults($option);

        if (!$defaults) {
            wp_send_json_error(array('message' => 'Invalid option'));
        }

        $value = isset($_POST['value']) ? absint($_POST['value']) : 0;
        $value = max($defaults['min'], min($defaults['max'], $value));

        update_user_meta(get_current_user_id(), $option, $value);
        wp_send_json_success(array('message' => 'Saved', 'value' => $value));
    }

    private function resolve_screen_context() {
        $page      = isset($_POST['page']) ? sanitize_key($_POST['page']) : '';
        $target    = isset($_POST['target']) ? sanitize_text_field(wp_unslash($_POST['target'])) : '';
        $extra     = isset($_POST['extra']) ? sanitize_text_field(wp_unslash($_POST['extra'])) : '';
        $post_type = isset($_POST['post_type']) ? sanitize_key($_POST['post_type']) : '';
        $taxonomy  = isset($_POST['taxonomy']) ? sanitize_key($_POST['taxonomy']) : '';
        $pagenow   = isset($_POST['pagenow']) ? sanitize_file_name(wp_unslash($_POST['pagenow'])) : '';
        $post_id   = isset($_POST['post']) ? absint($_POST['post']) : 0;

        // 🖼 صفحه‌ی Wrapper: تنظیمات باید مربوط به صفحه‌ی داخل iframe باشد
        if ('nextsafar-wp-wrapper' === $page && '' !== $target) {
            $target_query = array();
            $query = parse_url($target, PHP_URL_QUERY);
            if ($query) {
                parse_str($query, $target_query);
            }
            if ($extra) {
                $extra_params = array();
                parse_str($extra, $extra_params);
                $target_query = array_merge($target_query, $extra_params);
            }

            if (preg_match('/^[a-z0-9_-]+$/', $target)) {
                $page    = sanitize_key($target);
                $pagenow = 'admin.php';
            } else {
                $target_file = basename(strtok($target, '?'));
                if ('admin.php' === $target_file && !empty($target_query['page'])) {
                    $page = sanitize_key($target_query['page']);
                } else {
                    $page = '';
                }
                $pagenow = $target_file;
            }

            if (!$post_type && !empty($target_query['post_type'])) {
                $post_type = sanitize_key($target_query['post_type']);
            }
            if (!$taxonomy && !empty($target_query['taxonomy'])) {
                $taxonomy = sanitize_key($target_query['taxonomy']);
            }
            if (!$post_id && !empty($target_query['post'])) {
                $post_id = absint($target_query['post']);
            }
        }

        // ── ۱) صفحات NextSafar ──
        if ($page) {
            switch ($page) {
                case 'nextsafar-admin':
                    return array('type' => 'dashboard');

                case 'nextsafar-posts':
                case 'nextsafar-pages':
                case 'nextsafar-cpt':
                    return array('type' => 'per_page', 'option' => 'nextsafar_items_per_page');

                case 'nextsafar-media':
                    return array('type' => 'media_per_page');

                case 'nextsafar-post-editor':
                    $pt = $post_type ? $post_type : 'post';
                    return array('type' => 'editor', 'post_type' => $pt, 'post_id' => $post_id);

                case 'nextsafar-categories':
                    return array(
                        'type'  => 'links',
                        'title' => 'تنظیمات مرتبط',
                        'links' => $this->get_taxonomy_links('category'),
                        'note'  => 'این صفحه همه‌ی دسته‌ها را یکجا نمایش می‌دهد؛ صفحه‌بندی در جدول پیشرفته وردپرس در دسترس است.',
                    );

                case 'nextsafar-cpt-taxonomy':
                    return array(
                        'type'  => 'links',
                        'title' => 'تنظیمات مرتبط',
                        'links' => $this->get_taxonomy_links($taxonomy),
                        'note'  => 'این صفحه همه‌ی آیتم‌ها را یکجا نمایش می‌دهد؛ صفحه‌بندی در جدول پیشرفته وردپرس در دسترس است.',
                    );

                case 'nextsafar-news':
                case 'nextsafar-news-manual':
                case 'nextsafar-news-filter':
                    return array(
                        'type'  => 'links',
                        'title' => 'تنظیمات اخبار',
                        'links' => array(
                            array(
                                'url'   => admin_url('admin.php?page=nextsafar-news-settings'),
                                'icon'  => 'settings',
                                'label' => 'تنظیمات اخبار',
                                'desc'  => 'کلیدهای API، زمان‌بندی و بازنویسی هوشمند',
                            ),
                            array(
                                'url'   => admin_url('admin.php?page=nextsafar-news-filter'),
                                'icon'  => 'tools',
                                'label' => 'فیلترهای اخبار',
                                'desc'  => 'قوانین پذیرش و رد خبر',
                            ),
                        ),
                    );

                case 'nextsafar-post-generator':
                    return array(
                        'type'  => 'links',
                        'title' => 'تنظیمات تولید پست',
                        'links' => array(
                            array(
                                'url'   => admin_url('admin.php?page=nextsafar-pg-settings'),
                                'icon'  => 'settings',
                                'label' => 'تنظیمات API',
                                'desc'  => 'کلیدها و منابع تولید پست هوشمند',
                            ),
                        ),
                    );

                case 'nextsafar-news-settings':
                case 'nextsafar-pg-settings':
                case 'nextsafar-role-access':
                case 'nextsafar-updates':
                    return array(
                        'type'    => 'empty',
                        'message' => 'تنظیمات این صفحه در خود صفحه قرار دارد.',
                        'hint'    => 'برای تغییر، از فرم‌های همین صفحه استفاده کنید.',
                    );
            }

            return array('type' => 'empty');
        }

        // ── ۲) صفحات native وردپرس (مستقیم یا داخل Wrapper) ──
        switch ($pagenow) {
            case 'edit.php':
                $pt = $post_type ? $post_type : 'post';
                if (post_type_exists($pt)) {
                    return array('type' => 'per_page', 'option' => 'edit_' . $pt . '_per_page');
                }
                break;

            case 'edit-tags.php':
                $tax = $taxonomy ? $taxonomy : 'category';
                if (taxonomy_exists($tax)) {
                    return array('type' => 'per_page', 'option' => 'edit_' . $tax . '_per_page');
                }
                break;

            case 'post.php':
            case 'post-new.php':
                $pt = $post_type;
                if (!$pt && $post_id) {
                    $pt = get_post_type($post_id);
                }
                if (!$pt) {
                    $pt = 'post';
                }
                if (post_type_exists($pt)) {
                    return array('type' => 'editor', 'post_type' => $pt, 'post_id' => $post_id);
                }
                break;

            case 'upload.php':
                return array('type' => 'per_page', 'option' => 'upload_per_page');

            case 'users.php':
                return array('type' => 'per_page', 'option' => 'users_per_page');

            case 'edit-comments.php':
                return array('type' => 'per_page', 'option' => 'edit_comments_per_page');

            case 'plugins.php':
                return array('type' => 'per_page', 'option' => 'plugins_per_page');
        }

        return array('type' => 'empty');
    }

    /**
     * لینک جدول پیشرفته‌ی تاکسونومی در وردپرس (داخل Wrapper)
     */
    private function get_taxonomy_links($taxonomy) {
        $taxonomy = $taxonomy ? $taxonomy : 'category';
        $target   = 'edit-tags.php?taxonomy=' . $taxonomy;
        $url      = class_exists('NextSafar_WP_Pages_Wrapper')
            ? NextSafar_WP_Pages_Wrapper::build_wrapper_url($target)
            : admin_url($target);

        return array(
            array(
                'url'   => $url,
                'icon'  => 'category',
                'label' => 'جدول پیشرفته‌ی دسته‌بندی‌ها',
                'desc'  => 'صفحه‌بندی، ویرایش سریع و عملیات گروهی',
            ),
        );
    }

    public function ajax_get_screen_options() {
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => 'Permission denied'));
        }
        if (empty($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'nextsafar_dashboard_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed'));
        }

        $context = $this->resolve_screen_context();

        switch ($context['type']) {
            case 'dashboard':
                $html = $this->get_dashboard_options_html();
                break;

            case 'per_page':
                $html = $this->get_per_page_options_html($context['option']);
                break;

            case 'media_per_page':
                $html = $this->get_media_options_html();
                break;

            case 'editor':
                $html = $this->get_editor_options_html($context['post_type'], $context['post_id']);
                break;

            case 'links':
                $html = $this->get_links_options_html($context);
                break;

            default:
                $html = $this->get_empty_options_html(
                    isset($context['message']) ? $context['message'] : '',
                    isset($context['hint']) ? $context['hint'] : ''
                );
        }

        /**
         * ماژول‌های دیگر می‌توانند تنظیمات صفحه‌ی خودشان را به دراپ‌داون اضافه کنند
         */
        $html = apply_filters('nextsafar_screen_options_html', $html, $context);

        wp_send_json_success(array('html' => $html, 'type' => $context['type']));
    }

    /**
     * پنل «تعداد در هر صفحه» — ذخیره در user meta از طریق AJAX
     */
    private function get_per_page_options_html($option) {
        $defaults = $this->get_per_page_option_defaults($option);
        if (!$defaults) {
            return $this->get_empty_options_html();
        }

        $current = absint(get_user_meta(get_current_user_id(), $option, true));
        if ($current < $defaults['min'] || $current > $defaults['max']) {
            $current = $defaults['default'];
        }

        ob_start();
        ?>
        <form id="nextsafar-screen-options-form" class="nextsafar-screen-options-form" data-apply="ajax">
            <div class="screen-options-section">
                <div class="screen-options-section-title">
                    <?php NextSafar_Icons::display('tools', 15); ?>
                    <span>تنظیمات صفحه‌بندی</span>
                </div>
                <div class="screen-options-row">
                    <label for="nextsafar-per-page-input">تعداد در هر صفحه</label>
                    <div class="screen-options-input-wrap">
                        <input type="number" step="1"
                               id="nextsafar-per-page-input" name="per_page"
                               min="<?php echo esc_attr($defaults['min']); ?>"
                               max="<?php echo esc_attr($defaults['max']); ?>"
                               value="<?php echo esc_attr($current); ?>">
                        <span class="screen-options-unit">آیتم</span>
                    </div>
                </div>
                <p class="screen-options-hint">
                    مقدار مجاز: بین <?php echo esc_html($defaults['min']); ?> تا <?php echo esc_html($defaults['max']); ?> — پس از ذخیره، صفحه رفرش می‌شود.
                </p>
                <input type="hidden" name="option_name" value="<?php echo esc_attr($option); ?>">
            </div>
            <button type="submit" class="screen-options-submit">ذخیره تنظیمات</button>
        </form>
        <?php
        return ob_get_clean();
    }

    /**
     * پنل تنظیمات رسانه‌ها — اعمال از طریق پارامتر per_page در URL
     * (هماهنگ با گرید رسانه در views/admin/pages/media.php)
     */
    private function get_media_options_html() {
        $options = array(50, 100, 150, 200, 250, 300);
        $current = isset($_POST['per_page']) ? absint($_POST['per_page']) : 0;
        if (!in_array($current, $options, true)) {
            $current = 50;
        }

        ob_start();
        ?>
        <form id="nextsafar-screen-options-form" class="nextsafar-screen-options-form" data-apply="url">
            <div class="screen-options-section">
                <div class="screen-options-section-title">
                    <?php NextSafar_Icons::display('media', 15); ?>
                    <span>تنظیمات نمایش رسانه‌ها</span>
                </div>
                <div class="screen-options-row">
                    <label for="nextsafar-per-page-input">تعداد در هر صفحه</label>
                    <div class="screen-options-input-wrap">
                        <select id="nextsafar-per-page-input" name="per_page">
                            <?php foreach ($options as $option) : ?>
                                <option value="<?php echo esc_attr($option); ?>" <?php selected($current, $option); ?>>
                                    <?php echo esc_html($option); ?> تصویر
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <p class="screen-options-hint">این مقدار روی گرید رسانه‌های همین صفحه اعمال می‌شود.</p>
            </div>
            <button type="submit" class="screen-options-submit">اعمال تنظیمات</button>
        </form>
        <?php
        return ob_get_clean();
    }

    private function get_dashboard_options_html() {
        $widgets  = array();
        $settings = array();

        if (class_exists('NextSafar_Dashboard_Content')) {
            $widgets  = NextSafar_Dashboard_Content::widget_registry();
            $settings = NextSafar_Dashboard_Content::widget_settings();
        }

        ob_start();
        ?>
        <form id="nextsafar-screen-options-form" class="nextsafar-screen-options-form" data-apply="ajax">
            <div class="screen-options-section">
                <div class="screen-options-section-title">
                    <?php NextSafar_Icons::display('widgets', 15); ?>
                    <span>ویجت‌های داشبورد</span>
                </div>
                <?php if (empty($widgets)) : ?>
                    <p class="screen-options-hint">ویجتی برای تنظیم وجود ندارد.</p>
                <?php else : ?>
                    <p class="screen-options-hint screen-options-hint-first">ویجت‌هایی که می‌خواهید در داشبورد نمایش داده شوند:</p>
                    <div class="screen-options-checklist">
                        <?php foreach ($widgets as $widget_id => $title) :
                            $enabled = !isset($settings[$widget_id])
                                || !isset($settings[$widget_id]['enabled'])
                                || $settings[$widget_id]['enabled'];
                            ?>
                            <label class="screen-options-check">
                                <input type="checkbox" name="widgets[]"
                                       value="<?php echo esc_attr($widget_id); ?>"
                                       <?php checked($enabled); ?>>
                                <span><?php echo esc_html($title); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <button type="submit" class="screen-options-submit">ذخیره تنظیمات</button>
        </form>
        <?php
        return ob_get_clean();
    }

    /**
     * پنل «دسترسی سریع به تنظیمات» برای صفحاتی که صفحه‌ی تنظیمات جدا دارند
     */
    private function get_links_options_html($context) {
        $links = isset($context['links']) ? $context['links'] : array();
        $title = !empty($context['title']) ? $context['title'] : 'تنظیمات مرتبط';

        if (empty($links)) {
            return $this->get_empty_options_html();
        }

        ob_start();
        ?>
        <div class="screen-options-section">
            <div class="screen-options-section-title">
                <?php NextSafar_Icons::display('settings', 15); ?>
                <span><?php echo esc_html($title); ?></span>
            </div>
            <div class="screen-options-links">
                <?php foreach ($links as $link) : ?>
                    <a class="screen-options-link" href="<?php echo esc_url($link['url']); ?>">
                        <span class="screen-options-link-icon">
                            <?php NextSafar_Icons::display(!empty($link['icon']) ? $link['icon'] : 'settings', 16); ?>
                        </span>
                        <span class="screen-options-link-text">
                            <strong><?php echo esc_html($link['label']); ?></strong>
                            <?php if (!empty($link['desc'])) : ?>
                                <small><?php echo esc_html($link['desc']); ?></small>
                            <?php endif; ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php if (!empty($context['note'])) : ?>
                <p class="screen-options-note"><?php echo esc_html($context['note']); ?></p>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * حالت خالیِ استاندارد برای صفحاتی که واقعاً تنظیمی ندارند
     */
    private function get_empty_options_html($message = '', $hint = '') {
        $message = $message ? $message : 'این صفحه تنظیمات قابل تغییر ندارد.';

        ob_start();
        ?>
        <div class="screen-options-empty">
            <div class="screen-options-empty-icon">
                <?php NextSafar_Icons::display('settings', 22); ?>
            </div>
            <p><?php echo esc_html($message); ?></p>
            <?php if ($hint) : ?>
                <small><?php echo esc_html($hint); ?></small>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * 🆕 پنل تنظیمات ویرایشگر (افزودن/ویرایش نوشته و CPT)
     * چیدمان ستون‌ها + نمایش/مخفی‌سازی پنل‌ها (metabox)
     */
    private function get_editor_options_html($post_type, $post_id) {
        if (!post_type_exists($post_type)) {
            return $this->get_empty_options_html();
        }

        $layout = absint(get_user_option('screen_layout_' . $post_type));
        if ($layout < 1 || $layout > 2) {
            $layout = 2;
        }

        $panels = $this->get_editor_panels($post_type, $post_id);

        $hidden = get_user_option('metaboxhidden_' . $post_type);
        if (!is_array($hidden)) {
            $hidden = in_array($post_type, array('post', 'page', 'attachment'), true)
                ? array('slugdiv', 'trackbacksdiv', 'postcustom', 'postexcerpt', 'commentstatusdiv', 'commentsdiv', 'authordiv', 'revisionsdiv')
                : array('slugdiv');
        }

        ob_start();
        ?>
        <form id="nextsafar-screen-options-form" class="nextsafar-screen-options-form" data-apply="editor">
            <div class="screen-options-section">
                <div class="screen-options-section-title">
                    <?php NextSafar_Icons::display('tools', 15); ?>
                    <span>چیدمان صفحه</span>
                </div>
                <div class="screen-options-layout">
                    <label class="screen-options-layout-opt">
                        <input type="radio" name="layout" value="1" <?php checked($layout, 1); ?>>
                        <span>۱ ستونه</span>
                    </label>
                    <label class="screen-options-layout-opt">
                        <input type="radio" name="layout" value="2" <?php checked($layout, 2); ?>>
                        <span>۲ ستونه</span>
                    </label>
                </div>
            </div>

            <?php if (!empty($panels)) : ?>
                <div class="screen-options-section screen-options-section-gap">
                    <div class="screen-options-section-title">
                        <?php NextSafar_Icons::display('widgets', 15); ?>
                        <span>پنل‌های صفحه</span>
                    </div>
                    <p class="screen-options-hint screen-options-hint-first">پنل‌هایی که می‌خواهید در ویرایشگر نمایش داده شوند:</p>
                    <div class="screen-options-checklist">
                        <?php foreach ($panels as $panel_id => $panel_title) : ?>
                            <label class="screen-options-check">
                                <input type="checkbox" name="panels[]"
                                       value="<?php echo esc_attr($panel_id); ?>"
                                       <?php checked(!in_array($panel_id, $hidden, true)); ?>>
                                <span><?php echo esc_html($panel_title); ?></span>
                            </label>
                            <input type="hidden" name="known[]" value="<?php echo esc_attr($panel_id); ?>">
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <input type="hidden" name="post_type" value="<?php echo esc_attr($post_type); ?>">
            <button type="submit" class="screen-options-submit">ذخیره تنظیمات</button>
        </form>
        <?php
        return ob_get_clean();
    }

    /**
     * فهرست پنل‌های ویرایشگر: پنل‌های هسته + پنل‌های خود پلاگین
     * (بدون اجرای هوک add_meta_boxes — امن برای AJAX)
     */
    private function get_editor_panels($post_type, $post_id) {
        $panels = $this->get_editor_core_panels($post_type, $post_id);

        foreach ($this->get_editor_plugin_panels($post_type) as $id => $title) {
            if (!isset($panels[$id])) {
                $panels[$id] = $title;
            }
        }

        return apply_filters('nextsafar_editor_panels', $panels, $post_type, $post_id);
    }

    /**
     * پنل‌های خود پلاگین به تفکیک post type (مطابق inc/metaboxes)
     */
    private function get_editor_plugin_panels($post_type) {
        $panels = array();

        $map = array(
            'hotel' => array(
                'hotel_info_metabox' => 'اطلاعات هتل',
                'hotel_featured_box' => 'هتل برگزیده',
            ),
            'airport' => array(
                'nextsafar_airport_info'       => 'اطلاعات فرودگاه',
                'nextsafar_airport_facilities' => 'امکانات فرودگاه',
                'nextsafar_airport_services'   => 'خدمات فرودگاه',
                'nextsafar_airport_airlines'   => 'خطوط هوایی (ایرلاین‌ها)',
            ),
            'destination' => array(
                'nextsafar_destination_info'  => 'اطلاعات مقصد گردشگری',
                'nextsafar_destination_hours' => 'ساعات کاری',
            ),
            'restaurant' => array(
                'nextsafar_restaurant_info'       => 'اطلاعات رستوران',
                'nextsafar_restaurant_hours'      => 'ساعات کاری',
                'nextsafar_restaurant_facilities' => 'امکانات رستوران',
            ),
            'hospital' => array(
                'nextsafar_hospital_info'  => 'اطلاعات بیمارستان',
                'nextsafar_hospital_hours' => 'ساعات کاری',
            ),
            'visa' => array(
                'nextsafar_visa_banner'      => 'عکس بنر ویزا',
                'nextsafar_visa_prices'      => 'قیمت‌های مختلف ویزا',
                'nextsafar_visa_info'        => 'اطلاعات ویزا',
                'nextsafar_visa_documents'   => 'مدارک مورد نیاز ویزا',
                'nextsafar_visa_description' => 'توضیحات ویزا',
            ),
            'travelguide' => array(
                'nextsafar_travelguide_info' => 'اطلاعات کامل راهنمای سفر',
            ),
            'travelnews' => array(
                'nextsafar_news_source_info' => 'اطلاعات منبع خبر',
                'nextsafar_news_filter_info' => 'اطلاعات فیلتر هوشمند',
            ),
        );

        if (isset($map[$post_type])) {
            $panels = $map[$post_type];
        }

        // گالری تصاویر
        if (in_array($post_type, array('hotel', 'destination', 'flight', 'restaurant', 'airport', 'hospital', 'travelnews', 'post'), true)) {
            $panels['nextsafar_entity_gallery'] = 'گالری تصاویر';
        }

        // پرچم کشور
        if (in_array($post_type, array('airport', 'visa'), true)) {
            $panels['nextsafar_country_flag'] = 'پرچم کشور';
        }

        // اطلاعات مکانی و سینک
        if (in_array($post_type, array('hotel', 'airport', 'destination', 'restaurant', 'hospital', 'tour'), true)) {
            $panels['ns_geo_sync'] = 'اطلاعات مکانی و سینک';
        }

        return $panels;
    }

    /**
     * پنل‌های استاندارد هسته‌ی وردپرس (خارج از هوک add_meta_boxes ثبت می‌شوند)
     */
    private function get_editor_core_panels($post_type, $post_id) {
        $panels = array();

        $taxonomies = get_object_taxonomies($post_type, 'objects');
        foreach ($taxonomies as $tax) {
            if ('post_format' === $tax->name) {
                continue;
            }
            $label = !empty($tax->labels->singular_name) ? $tax->labels->singular_name : $tax->label;
            if ($tax->hierarchical) {
                $panels[$tax->name . 'div'] = $label;
            } else {
                $panels['tagsdiv-' . $tax->name] = $label;
            }
        }

        if (post_type_supports($post_type, 'thumbnail')) {
            $panels['postimagediv'] = 'تصویر شاخص';
        }
        if (post_type_supports($post_type, 'excerpt')) {
            $panels['postexcerpt'] = 'چکیده';
        }
        if (post_type_supports($post_type, 'author')) {
            $panels['authordiv'] = 'نویسنده';
        }
        if (post_type_supports($post_type, 'comments')) {
            $panels['commentstatusdiv'] = 'بحث';
        }
        if (post_type_supports($post_type, 'custom-fields')) {
            $panels['postcustom'] = 'زمینه‌های دلخواه';
        }
        if (post_type_supports($post_type, 'revisions') && $post_id) {
            $panels['revisionsdiv'] = 'بازبینی‌ها';
        }

        $panels['slugdiv'] = 'نامک';

        $pto = get_post_type_object($post_type);
        if ($pto && !empty($pto->hierarchical)) {
            $panels['pageparentdiv'] = 'ویژگی‌های برگه';
        }

        if ('post' === $post_type) {
            $panels['trackbacksdiv'] = 'ارسال بازتاب';
            if (current_theme_supports('post-formats')) {
                $panels['formatdiv'] = 'قالب نوشته';
            }
        }

        if (defined('WPSEO_VERSION')) {
            $panels['wpseo_meta'] = 'Yoast SEO';
        }

        return $panels;
    }

    /**
     * 🆕 ذخیره‌ی تنظیمات ویرایشگر (چیدمان + پنل‌ها) در user meta
     */
    public function ajax_save_editor_options() {
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => 'Permission denied'));
        }
        if (empty($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'nextsafar_dashboard_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed'));
        }

        $post_type = isset($_POST['post_type']) ? sanitize_key($_POST['post_type']) : '';
        if (!post_type_exists($post_type)) {
            wp_send_json_error(array('message' => 'Invalid post type'));
        }

        $user_id = get_current_user_id();

        if (isset($_POST['layout'])) {
            $layout = (1 === absint($_POST['layout'])) ? 1 : 2;
            update_user_meta($user_id, 'screen_layout_' . $post_type, $layout);
        }

        if (isset($_POST['known']) && is_array($_POST['known'])) {
            $known   = array_map('sanitize_key', wp_unslash($_POST['known']));
            $visible = (isset($_POST['panels']) && is_array($_POST['panels']))
                ? array_map('sanitize_key', wp_unslash($_POST['panels']))
                : array();

            $hidden = array_values(array_diff($known, $visible));

            // پنل‌هایی که در این فرم نبودند را دست‌نخورده نگه دار
            $existing = get_user_option('metaboxhidden_' . $post_type);
            if (is_array($existing)) {
                foreach ($existing as $h) {
                    if (!in_array($h, $known, true)) {
                        $hidden[] = $h;
                    }
                }
            }

            update_user_meta($user_id, 'metaboxhidden_' . $post_type, array_values(array_unique($hidden)));
        }

        wp_send_json_success(array('message' => 'Saved'));
    }    

    public function ajax_save_dashboard_widgets() {
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => 'Permission denied'));
        }
        if (empty($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'nextsafar_dashboard_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed'));
        }

        $user_id = get_current_user_id();
        $enabled_widgets = isset($_POST['widgets']) ? array_map('sanitize_key', (array) $_POST['widgets']) : array();

        $all_widgets = array();
        if (class_exists('NextSafar_Dashboard_Content')) {
            $all_widgets = NextSafar_Dashboard_Content::widget_registry();
        }

        $settings = array();
        foreach ($all_widgets as $widget_id => $title) {
            $settings[$widget_id] = array(
                'enabled' => in_array($widget_id, $enabled_widgets, true),
            );
        }

        update_user_meta($user_id, 'nextsafar_dashboard_widgets', $settings);
        wp_send_json_success(array('message' => 'Widget settings saved'));
    }
}