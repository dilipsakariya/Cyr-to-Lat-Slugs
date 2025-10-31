<?php
/*
Plugin Name: Cyr->Lat Slugs
Description: Transliteration of Cyrillic to Latin for slugs, including WooCommerce, It will automatically update all existing slugs once upon activation.
*/

/*
* Plugin Name:  Cyr->Lat Slugs
* Plugin URI: https://wpguru.co
* Description: Transliteration of Cyrillic to Latin for slugs, including WooCommerce, It will automatically update all existing slugs once upon activation.
* Version: 1.0.0
* Author: WP Guru
* Author URI: https://wpguru.co
* Author Email: info@wpguru.com
*/

function bg_cyr_to_lat_map() {
    return [
        'А'=>'a','Б'=>'b','В'=>'v','Г'=>'g','Д'=>'d','Е'=>'e','Ж'=>'zh','З'=>'z','И'=>'i','Й'=>'y',
        'К'=>'k','Л'=>'l','М'=>'m','Н'=>'n','О'=>'o','П'=>'p','Р'=>'r','С'=>'s','Т'=>'t','У'=>'u',
        'Ф'=>'f','Х'=>'h','Ц'=>'ts','Ч'=>'ch','Ш'=>'sh','Щ'=>'sht','Ъ'=>'a','Ь'=>'','Ю'=>'yu','Я'=>'ya',
        'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y',
        'к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u',
        'ф'=>'f','х'=>'h','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'sht','ъ'=>'a','ь'=>'','ю'=>'yu','я'=>'ya',
    ];
}

function bg_transliterate_slug( $title ) {
    $map = bg_cyr_to_lat_map();
    $title = strtr( $title, $map );
    $title = strtolower( $title );
    $title = preg_replace( '/[^a-z0-9\s\-]/', '', $title );
    $title = preg_replace( '/[\s\-]+/', '-', trim($title) );
    return trim( $title, '-' );
}

// Apply to all NEW slugs going forward
// add_filter( 'sanitize_title', 'bg_transliterate_slug', 9 );
// Optionally for file names:
// add_filter( 'sanitize_file_name', 'bg_transliterate_slug', 9 );

function bg_update_all_slugs_once_safe() {
    if ( ! current_user_can('manage_options') ) return;
    if ( get_option('bg_slug_update_all_done_v2') ) return; // run only once

    // --- 1) Posts / Pages / Products (public post types) ---
    $post_types = get_post_types(['public' => true], 'names');
    foreach ( $post_types as $pt ) {
        $ids = get_posts([
            'post_type'      => $pt,
            'posts_per_page' => -1,
            'post_status'    => 'any',
            'fields'         => 'ids',
        ]);
        foreach ( $ids as $post_id ) {
            $new_slug = bg_transliterate_slug( get_the_title( $post_id ) );
            if ( $new_slug ) {
                wp_update_post([
                    'ID'        => $post_id,
                    'post_name' => $new_slug,
                ]);
            }
            $product = wc_get_product( $post_id );

            if ( $product ) {
                $attributes = $product->get_attributes();

                foreach ( $attributes as $attribute ) {
                    // Get attribute label
                    $label = wc_attribute_label( $attribute->get_name() );

                    // Get attribute values
                    if ( $attribute->is_taxonomy() ) {
                        // For global attributes (pa_color, pa_size, etc.)
                        $terms = wp_get_post_terms( $product->get_id(), $attribute->get_name(), [] );
                        foreach ( $terms as $term ) {
                            $new_slug = bg_transliterate_slug( $term->name );
                            if ( $new_slug && $new_slug !== $term->slug ) {
                                wp_update_term( $term->term_id, $attribute->get_name(), ['slug' => $new_slug] );
                            }
                        }
                    }

                    // echo "<p><strong>{$label}:</strong> {$values}</p>";
                }
            }
        }
    }

    // --- 2) Taxonomies, but SKIP product attribute taxonomies (pa_*) ---
    $taxonomies = get_taxonomies([], 'names');

    foreach ( $taxonomies as $tax ) {
        
        $terms = get_terms([
            'taxonomy'   => $tax,
            'hide_empty' => false,
        ]);
        if ( is_wp_error($terms) ) continue;

        foreach ( $terms as $term ) {
            $new_slug = bg_transliterate_slug( $term->name );
            if ( $new_slug && $new_slug !== $term->slug ) {
                wp_update_term( $term->term_id, $tax, ['slug' => $new_slug] );
            }
        }
    }

    update_option('bg_slug_update_all_done_v2', true);
}
add_action( 'admin_init', 'bg_update_all_slugs_once_safe' );
