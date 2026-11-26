<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ============================================
 * Helper Function: ثبت آیکون CPT
 * ============================================
 */
function nextsafar_register_cpt_icon( $post_type, $icon, $type = 'svg-inline' ) {
    global $nextsafar_cpt_icons;
    if ( ! is_array( $nextsafar_cpt_icons ) ) {
        $nextsafar_cpt_icons = array();
    }
    $nextsafar_cpt_icons[ $post_type ] = array(
        'type' => $type,
        'icon' => $icon,
    );
}

/**
 * ثبت چند آیکون یکجا
 */
function nextsafar_register_cpt_icons( $icons ) {
    foreach ( $icons as $post_type => $icon ) {
        if ( is_array( $icon ) ) {
            nextsafar_register_cpt_icon(
                $post_type,
                $icon['icon'],
                isset( $icon['type'] ) ? $icon['type'] : 'svg-inline'
            );
        } else {
            $type = 'svg-inline';
            if ( strpos( $icon, 'dashicons-' ) === 0 ) {
                $type = 'dashicon';
            } elseif ( filter_var( $icon, FILTER_VALIDATE_URL ) ) {
                $type = 'svg-url';
            } elseif ( file_exists( $icon ) ) {
                $type = 'svg-file';
            }
            nextsafar_register_cpt_icon( $post_type, $icon, $type );
        }
    }
}

function nextsafar_get_registered_cpt_icons() {
    global $nextsafar_cpt_icons;
    return is_array( $nextsafar_cpt_icons ) ? $nextsafar_cpt_icons : array();
}

/**
 * ثبت آیکون برای منوهای غیر CPT
 */
function nextsafar_register_menu_icon( $slug, $icon, $type = 'svg-inline' ) {
    global $nextsafar_menu_icons;
    if ( ! is_array( $nextsafar_menu_icons ) ) {
        $nextsafar_menu_icons = array();
    }
    if ( empty( $type ) || $type === 'svg-inline' ) {
        if ( strpos( $icon, 'dashicons-' ) === 0 ) {
            $type = 'dashicon';
        } elseif ( filter_var( $icon, FILTER_VALIDATE_URL ) ) {
            $type = 'svg-url';
        } elseif ( file_exists( $icon ) ) {
            $type = 'svg-file';
        } else {
            $type = 'svg-inline';
        }
    }
    $nextsafar_menu_icons[ $slug ] = array(
        'type' => $type,
        'icon' => $icon,
    );
}

function nextsafar_register_menu_icons( $icons ) {
    foreach ( $icons as $slug => $icon ) {
        if ( is_array( $icon ) ) {
            nextsafar_register_menu_icon(
                $slug,
                $icon['icon'],
                isset( $icon['type'] ) ? $icon['type'] : 'svg-inline'
            );
        } else {
            nextsafar_register_menu_icon( $slug, $icon );
        }
    }
}

function nextsafar_get_registered_menu_icons() {
    global $nextsafar_menu_icons;
    return is_array( $nextsafar_menu_icons ) ? $nextsafar_menu_icons : array();
}

/**
 * Helper Function: ساخت URL برای Post Editor
 *
 * استفاده:
 * nextsafar_editor_url( 'post' )           → افزودن post
 * nextsafar_editor_url( 'post', 123 )      → ویرایش post با ID 123
 * nextsafar_editor_url( 'tour' )           → افزودن tour
 * nextsafar_editor_url( 'page', 456 )      → ویرایش page با ID 456
 */
function nextsafar_editor_url( $post_type, $post_id = 0 ) {
    if ( $post_id > 0 ) {
        return admin_url( 'post.php?post=' . absint( $post_id ) . '&action=edit' );
    }
    $url = admin_url( 'post-new.php' );
    if ( 'post' !== $post_type ) {
        $url = add_query_arg( 'post_type', sanitize_key( $post_type ), $url );
    }
    return $url;
}

if ( ! function_exists( 'nextsafar_user_can_menu' ) ) {
    /**
     * 🔐 آیا کاربر فعلی اجازه دیدن/دسترسی به این منو را دارد؟
     * برای ادمین کل همیشه true؛ برای بقیه بر اساس تنظیمات صفحه «دسترسی‌ها»
     */
    function nextsafar_user_can_menu( $slug ) {
        $core = nextsafar();
        if ( ! $core || empty( $core->role_access ) ) {
            return true;
        }
        return (bool) $core->role_access->user_can_access_menu( $slug );
    }
}

if ( ! function_exists( 'nextsafar_acquire_lock' ) ) {
    /**
     * 🔒 قفل اتمیک وردپرس.
     * add_option() اتمیک است: اگر option از قبل وجود داشته باشد false برمی‌گرداند.
     * (وردپرس تابع add_transient ندارد.)
     */
    function nextsafar_acquire_lock( $key, $ttl = 300 ) {
        $option = 'nextsafar_lock_' . sanitize_key( $key );
        $ttl    = max( 10, (int) $ttl );

        $existing = get_option( $option, false );
        if ( false !== $existing ) {
            $expires = ( is_array( $existing ) && isset( $existing['expires'] ) ) ? (int) $existing['expires'] : 0;
            if ( $expires > 0 && $expires < time() ) {
                delete_option( $option ); // قفل منقضی‌شده را بردار
            }
        }

        return (bool) add_option( $option, array( 'expires' => time() + $ttl ), '', 'no' );
    }
}

if ( ! function_exists( 'nextsafar_release_lock' ) ) {
    function nextsafar_release_lock( $key ) {
        delete_option( 'nextsafar_lock_' . sanitize_key( $key ) );
    }
}

if ( ! function_exists( 'nextsafar_refresh_lock' ) ) {
    /**
     * تمدید قفل (heartbeat) — برای عملیات چندمرحله‌ای که ممکن است طول بکشند.
     */
    function nextsafar_refresh_lock( $key, $ttl = 300 ) {
        $option = 'nextsafar_lock_' . sanitize_key( $key );
        $ttl    = max( 10, (int) $ttl );
        if ( false === get_option( $option, false ) ) {
            return false;
        }
        update_option( $option, array( 'expires' => time() + $ttl ), false );
        return true;
    }
}

if ( ! function_exists( 'nextsafar_is_full_admin' ) ) {
    /**
     * فقط نقش administrator (ادمین کل). برای multisite، super admin هم مجاز است.
     */
    function nextsafar_is_full_admin( $user_id = 0 ) {
        $user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();
        if ( ! $user || ! $user->exists() ) {
            return false;
        }
        if ( function_exists( 'is_super_admin' ) && is_super_admin( $user->ID ) ) {
            return true;
        }
        return in_array( 'administrator', (array) $user->roles, true );
    }
}

if ( ! function_exists( 'nextsafar_get_all_admin_menus' ) ) {
    /**
     * همه‌ی منوهای ثبت‌شده‌ی وردپرس (core + افزونه‌ها + NextSafar) به‌همراه زیرمنوها.
     * خروجی: آرایه‌ای از [ slug, title, icon, type, children[] ]
     */
    function nextsafar_get_all_admin_menus() {
        global $menu, $submenu;
        $items = array();
        if ( empty( $menu ) || ! is_array( $menu ) ) {
            return $items;
        }

        // صفحات داخلی NextSafar که نباید در لیست دسترسی باشند (helper/hidden)
        $skip_slugs = array(
            'admin.php?page=nextsafar-role-access', // خود صفحه‌ی دسترسی‌ها
            'admin.php?page=nextsafar-wp-wrapper',
            'admin.php?page=nextsafar-cpt',
            'admin.php?page=nextsafar-cpt-taxonomy',
            'admin.php?page=nextsafar-post-editor',
        );

        foreach ( $menu as $item ) {
            if ( empty( $item[0] ) || empty( $item[2] ) ) {
                continue;
            }
            // جداکننده‌ها
            if ( isset( $item[4] ) && strpos( $item[4], 'wp-menu-separator' ) !== false ) {
                continue;
            }
            $slug = $item[2];
            if ( in_array( $slug, $skip_slugs, true ) ) {
                continue;
            }

            $title = wp_strip_all_tags( $item[0] );
            $title = trim( preg_replace( '/\s*\d+\s*$/', '', $title ) ); // حذف شمارنده‌ی آخر

            // نوع: هسته / افزونه / NextSafar
            $type = 'plugin';
            if ( strpos( $slug, 'nextsafar' ) === 0 ) {
                $type = 'nextsafar';
            } elseif ( in_array( $slug, array( 'index.php','edit.php','upload.php','link-manager.php','edit-comments.php','themes.php','plugins.php','users.php','tools.php','options-general.php','edit.php?post_type=page' ), true ) ) {
                $type = 'core';
            }

            $children = array();
            if ( ! empty( $submenu[ $slug ] ) && is_array( $submenu[ $slug ] ) ) {
                foreach ( $submenu[ $slug ] as $sub ) {
                    if ( empty( $sub[0] ) || empty( $sub[2] ) ) {
                        continue;
                    }
                    if ( in_array( $sub[2], $skip_slugs, true ) ) {
                        continue;
                    }
                    $children[] = array(
                        'slug'  => $sub[2],
                        'title' => wp_strip_all_tags( $sub[0] ),
                    );
                }
            }

            $items[] = array(
                'slug'     => $slug,
                'title'    => $title,
                'icon'     => isset( $item[6] ) ? $item[6] : '',
                'type'     => $type,
                'children' => $children,
            );
        }

        return $items;
    }
}