<?php
namespace PublishPress\Permissions;

/*
 * Description: In the Page Edit form, limit Page Template selection based on user's WP role or PressPermit group(s). 
 * Currently no admin GUI - edit source code to configure.
 * Author: Kevin Behrens
 */
\defined('ABSPATH') || exit;

class PageTemplateLimiter
{
    private $revision_templates = [];
	function __construct() {
		add_filter('theme_templates', array(&$this, 'fltThemeTemplates'), 10, 4 );
		add_filter('pre_post_page_template', array(&$this, 'filter_submission') );
        add_filter('add_post_metadata', [$this, 'filterMetadata'], 10, 5);
        add_filter('update_post_metadata', [$this, 'filterMetadata'], 10, 5);
        add_action('revisionary_new_revision_inserting', [$this, 'revisionTemplateContext'], 10, 2);
        add_action('revisionary_new_revision', [$this, 'clearRevisionTemplateContext']);
	}
	
	function fltThemeTemplates($page_templates, $theme_obj, $post, $post_type ) {
		return $this->filter_templates($page_templates);
	}

	private function filter_templates($page_templates) {
		global $current_user;
		
		$cfg = apply_filters('presspermit_page_template_restrictions', ['exempt_roles' => ['administrator' => true]]);

        $restricted_templates = $restricted_prefixes = $allow_by_role = $allow_prefix_by_role = $exempt_roles = [];
		foreach(['restricted_templates', 'restricted_prefixes', 'allow_by_role', 'allow_prefix_by_role', 'exempt_roles'] as $var) {
			if (isset($cfg[$var])) {
				$$var = (!empty($cfg[$var]) && is_array($cfg[$var])) ? $cfg[$var] : [];
			}
		}

		$allowed = array();
		$allowed_prefix = array();
		
		// Does this user have a role that is exempted from all restrictions?
		if ($exempt_roles && is_array($exempt_roles)) {
			foreach( $exempt_roles as $role => $allow_all ) {
				if ( $allow_all && ! empty($current_user->allcaps[$role]) ) {
					return $page_templates;
				}
			}
		}

		if ( empty($restricted_templates) && empty($restricted_prefixes) )
			return $page_templates;
		
		if ( ! empty($allow_by_role) )
			foreach( array_keys($allow_by_role) as $role )
				if ( ! empty($current_user->allcaps[$role]) )
					$allowed = array_merge($allowed, $allow_by_role[$role]);
		
		if ( ! empty($allow_prefix_by_role) )
			foreach( array_keys($allow_prefix_by_role) as $role )
				if ( ! empty($current_user->allcaps[$role]) )
					$allowed_prefix = array_merge($allowed_prefix, $allow_prefix_by_role[$role]);

		if ( defined('PRESSPERMIT_VERSION') ) {
			if ( ! empty($allow_by_group) )
				if ( $allow_by_group = array_intersect_key($allow_by_group, $current_user->groups) )
					foreach ( array_keys($allow_by_group) as $group_id )
						$allowed = array_merge($allowed, $allow_by_group[$group_id]);

			if ( ! empty($allow_prefix_by_group) )
				if ( $allow_prefix_by_group = array_intersect_key($allow_prefix_by_group, $current_user->groups) )
					foreach( array_keys($allow_prefix_by_group) as $group_id )
						$allowed_prefix = array_merge($allowed_prefix, $allow_prefix_by_group[$group_id]);
		}
		
		if ( $allowed )
			$allowed = array_unique($allowed);
		
		if ( $allowed_prefix )
			$allowed_prefix = array_unique($allowed_prefix);

		foreach ( $page_templates as $key => $page_template ) {
			$restricted = false;
			if ( ! empty($restricted_templates[$key]) )
				$restricted = true;
			elseif ( ! empty($restricted_prefixes) ) {
				foreach ( $restricted_prefixes as $pfx ) {
					if ( 0 === strpos($key, $pfx) ) {
						$restricted = true;
						break;
					}
				}
			}
			
			if ( $restricted ) {
				if ( $allowed && in_array($key, $allowed) )
					continue;
					
				if ( $allowed_prefix )
					foreach ( $allowed_prefix as $pfx )
						if ( 0 === strpos($key, $pfx) )
							continue 2;
				
				// didn't match allowed filenames or allowed prefixes
				unset($page_templates[$key]);
			}
		}
					
		return $page_templates;
	}
	

    private function templateAllowed($filename) {
        return is_string($filename) && isset($this->filter_templates([$filename => $filename])[$filename]);
    }

    function filterMetadata($check, $post_id, $key, $value, $unused = null) {
        if ('_wp_page_template' === $key && is_string($value)) {
            // Content-only saves may preserve an existing template without selecting a new one.
            if ($value === get_post_meta($post_id, $key, true)) {
                return $check;
            }
            $context = $this->revision_templates[$post_id] ?? null;
            if ($context && $context['blog'] === get_current_blog_id()
                && $context['user'] === get_current_user_id() && $context['template'] === $value) {
                return $check;
            }
        }
        if ('_wp_page_template' === $key && !$this->templateAllowed($value)) {
            return false;
        }
        return $check;
    }

    public function revisionTemplateContext($revision_id, $source_id)
    {
        $source = get_post($source_id);
        $revision = get_post($revision_id);
        if ($source && $revision && $source->post_type === $revision->post_type
            && (int) $revision->post_author === get_current_user_id()
            && (int) $revision->comment_count === (int) $source_id
            && in_array($revision->post_mime_type, ['draft-revision', 'pending-revision', 'future-revision'], true)
            && !in_array($revision->post_status, ['publish', 'private', 'future'], true)
            && current_user_can('copy_post', $source_id)
            && (function_exists('rvy_can_read_post') ? rvy_can_read_post($source_id) : current_user_can('read_post', $source_id))) {
            $this->revision_templates[$revision_id] = [
                'blog' => get_current_blog_id(), 'user' => get_current_user_id(),
                'template' => get_post_meta($source_id, '_wp_page_template', true),
            ];
        }
    }

    public function clearRevisionTemplateContext($revision_id)
    {
        unset($this->revision_templates[$revision_id]);
    }

    function filter_submission($page_template) {
        if (is_array($page_template)) {
            foreach ($page_template as $post_id => $filename) {
                if (!$this->templateAllowed($filename)) {
                    $page_template[$post_id] = get_post_meta((int) $post_id, '_wp_page_template', true);
                }
            }
            return $page_template;
        }
        if ($this->templateAllowed($page_template)) {
            return $page_template;
        }
        $post_id = PWP::POST_int('post_ID');
        return $post_id ? get_post_meta($post_id, '_wp_page_template', true) : '';
    }
}
