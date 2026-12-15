<?php

/**
 * Capability checks for Pro edit/update AJAX handlers.
 *
 * Called from updatePost() in:
 * - modules/content-board-pro/content-board-pro.php
 * - modules/content-overview-pro/content-overview-pro.php
 * - modules/calendar-pro/calendar-pro.php
 *
 * No existing helper gates post_status, post_author, or taxonomy
 * assignment on those handlers.
 *
 * @package PublishPress
 */

if (! class_exists('PP_Pro_Update_Post_Authorization')) {
    class PP_Pro_Update_Post_Authorization
    {
        /**
         * Last positive author ID from the request, or 0 when unchanged.
         *
         * @param mixed $post_author
         * @return int
         */
        public static function requested_author_id($post_author)
        {
            if (! is_array($post_author)) {
                $post_author = [$post_author];
            }

            $real_author = 0;
            foreach ($post_author as $author_id) {
                $author_id = (int) $author_id;
                if ($author_id > 0) {
                    $real_author = $author_id;
                }
            }

            return $real_author;
        }

        /**
         * Status values already filtered by getUserAuthorizedPostStatusOptions().
         *
         * @param array $authorized_status_values
         * @return array
         */
        public static function allowed_statuses(array $authorized_status_values)
        {
            return array_values($authorized_status_values);
        }

        /**
         * Decide which author ID may be written.
         *
         * author_id 0 means leave post_author unchanged. A different ID is
         * returned only when the user can edit others' posts. A multi-author
         * payload that still includes the current author does not change
         * post_author and does not fail the rest of the save.
         *
         * @param mixed $post_author
         * @param int   $current_author_id
         * @param bool  $can_edit_others
         * @return array{deny:bool,author_id:int}
         */
        public static function author_change($post_author, $current_author_id, $can_edit_others)
        {
            if (! is_array($post_author)) {
                $post_author = [$post_author];
            }

            $ids = [];
            foreach ($post_author as $author_id) {
                $author_id = (int) $author_id;
                if ($author_id > 0) {
                    $ids[] = $author_id;
                }
            }

            $current_author_id = (int) $current_author_id;
            $stored_author_id = empty($ids) ? 0 : (int) end($ids);
            if ($stored_author_id === 0 || $stored_author_id === $current_author_id) {
                return [
                    'deny' => false,
                    'author_id' => 0,
                ];
            }

            if ($can_edit_others) {
                return [
                    'deny' => false,
                    'author_id' => $stored_author_id,
                ];
            }

            if (in_array($current_author_id, $ids, true)) {
                return [
                    'deny' => false,
                    'author_id' => 0,
                ];
            }

            return [
                'deny' => true,
                'author_id' => 0,
            ];
        }

        /**
         * Public taxonomies shown in the edit modal. Internal taxonomies stay out.
         *
         * @param bool   $is_public
         * @param bool   $registered_for_post_type
         * @param string $taxonomy
         * @return bool
         */
        public static function taxonomy_editable($is_public, $registered_for_post_type, $taxonomy)
        {
            $blocked = [
                'author',
                'post_format',
                'post_status',
                'post_status_core_wp_pp',
                'post_visibility_pp',
                'pp_revision_status',
            ];

            return $is_public
                && $registered_for_post_type
                && ! in_array((string) $taxonomy, $blocked, true);
        }

        /**
         * Taxonomy keys used for both the capability check and wp_set_post_terms().
         *
         * @param mixed $post_taxonomies
         * @return array
         */
        public static function normalize_taxonomies($post_taxonomies)
        {
            if (! is_array($post_taxonomies)) {
                return [];
            }

            $normalized = [];
            foreach ($post_taxonomies as $taxonomy => $options) {
                $taxonomy_key = sanitize_key((string) $taxonomy);
                if ($taxonomy_key === '') {
                    continue;
                }
                if (! is_array($options)) {
                    $options = ($options === '' || $options === null) ? [] : [$options];
                }
                $normalized[$taxonomy_key] = $options;
            }

            return $normalized;
        }

        /**
         * @param string $post_status
         * @param array  $allowed_statuses
         * @param bool   $author_denied
         * @param array  $taxonomy_checks Each item: has_terms, editable, can_assign, terms_allowed.
         * @return string|null status|author|terms, or null when allowed.
         */
        public static function denial_code(
            $post_status,
            array $allowed_statuses,
            $author_denied,
            array $taxonomy_checks,
        ) {
            if (! in_array((string) $post_status, $allowed_statuses, true)) {
                return 'status';
            }

            if ($author_denied) {
                return 'author';
            }

            foreach ($taxonomy_checks as $check) {
                if (empty($check['has_terms'])) {
                    continue;
                }
                if (empty($check['editable']) || empty($check['can_assign']) || empty($check['terms_allowed'])) {
                    return 'terms';
                }
            }

            return null;
        }
    }
}

if (! trait_exists('PP_Pro_Update_Post_Guard')) {
    trait PP_Pro_Update_Post_Guard
    {
        /**
         * @param object $post
         * @param string $post_status
         * @param mixed  $post_author
         * @param mixed  $post_taxonomies
         * @return array{error:?string,author_id:int}
         */
        protected function pro_update_post_authorization($post, $post_status, $post_author, $post_taxonomies)
        {
            $post_type_object = get_post_type_object($post->post_type);
            $can_edit_others = $post_type_object
                && ! empty($post_type_object->cap->edit_others_posts)
                && current_user_can($post_type_object->cap->edit_others_posts);
            $author_change = PP_Pro_Update_Post_Authorization::author_change(
                $post_author,
                (int) $post->post_author,
                $can_edit_others,
            );

            $allowed_statuses = PP_Pro_Update_Post_Authorization::allowed_statuses(
                array_column($this->getUserAuthorizedPostStatusOptions($post->post_type, $post->ID), 'value'),
            );

            $taxonomy_checks = [];
            $post_taxonomies = PP_Pro_Update_Post_Authorization::normalize_taxonomies($post_taxonomies);
            $object_taxonomies = get_object_taxonomies($post->post_type);
            foreach ($post_taxonomies as $taxonomy => $options) {
                $taxonomy_object = get_taxonomy($taxonomy);
                $taxonomy_checks[] = [
                    'has_terms' => ! empty($options),
                    'editable' => $taxonomy_object && PP_Pro_Update_Post_Authorization::taxonomy_editable(
                        ! empty($taxonomy_object->public),
                        in_array($taxonomy, $object_taxonomies, true),
                        $taxonomy,
                    ),
                    'can_assign' => $taxonomy_object
                        && ! empty($taxonomy_object->cap->assign_terms)
                        && current_user_can($taxonomy_object->cap->assign_terms),
                    'terms_allowed' => $this->pro_update_post_terms_allowed($taxonomy_object, $options),
                ];
            }

            $code = PP_Pro_Update_Post_Authorization::denial_code(
                $post_status,
                $allowed_statuses,
                $author_change['deny'],
                $taxonomy_checks,
            );

            $messages = [
                'status' => __('You do not have permission to move post to selected post status.', 'publishpress-pro'),
                'author' => __('You do not have permission to change the author of this post.', 'publishpress-pro'),
                'terms' => __('You do not have permission to assign these terms.', 'publishpress-pro'),
            ];

            return [
                'error' => $messages[$code] ?? null,
                'author_id' => $author_change['author_id'],
            ];
        }

        /**
         * Existing terms need assign_term. New non-hierarchical terms need edit_terms.
         *
         * @param object|false $taxonomy_object
         * @param mixed        $options
         * @return bool
         */
        protected function pro_update_post_terms_allowed($taxonomy_object, $options)
        {
            if (empty($options) || ! is_array($options) || ! $taxonomy_object) {
                return empty($options);
            }

            foreach ($options as $option) {
                $term = term_exists($option, $taxonomy_object->name);
                $term_id = 0;
                if (is_array($term) && isset($term['term_id'])) {
                    $term_id = (int) $term['term_id'];
                } elseif (is_numeric($term)) {
                    $term_id = (int) $term;
                }

                if ($term_id > 0) {
                    if (! current_user_can('assign_term', $term_id)) {
                        return false;
                    }
                    continue;
                }

                if (! empty($taxonomy_object->hierarchical)) {
                    continue;
                }

                if (empty($taxonomy_object->cap->edit_terms) || ! current_user_can($taxonomy_object->cap->edit_terms)) {
                    return false;
                }
            }

            return true;
        }
    }
}
