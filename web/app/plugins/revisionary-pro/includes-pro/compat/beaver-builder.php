<?php
defined('ABSPATH') || exit;
	
/**
 * @package     PublishPress\Revisions\RevisionaryBeaverBuilder
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2026 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.0
 */
class RevisionaryBeaverBuilder
{		
	// minimal config retrieval to support pre-init usage by WP_Scoped_User before text domain is loaded
	function __construct() {
        if (rvy_get_option('permissions_compat_mode')) { return; }
		add_action('wp_print_scripts', [$this, 'submissionRedirect']);
		add_action('wp_ajax_revisionary_beaver_transition', [$this, 'ajaxWorkflowTransition']);
		add_filter('fl_builder_post_types', [$this, 'previewPostTypes']);

		// Native draft saves update the workflow revision without submitting it.
		add_filter('fl_builder_ui_bar_draft', [$this, 'flt_draft_caption']);
		// Review and Publish invoke the same capability-gated workflow action.
		add_filter('fl_builder_ui_bar_review', [$this, 'flt_review_caption']);
		add_filter('fl_builder_ui_bar_publish', [$this, 'flt_publish_caption']);
		
		if (defined('REVISIONARY_BEAVER_FILTER_EDIT_URL')) {
			add_filter('fl_get_edit_url', [$this, 'flt_edit_url'], 10, 2);
		}

		add_filter('page_link', [$this, 'fltPermalink'], 10, 2);
		add_filter('post_type_link', [$this, 'fltPermalink'], 10, 2);

		add_action('revisionary_queue_row_actions', [$this, 'actRevisionQueueRowActions'], 10, 2);

		add_filter('revisionary_admin_bar_absolute', [$this, 'fltAdminBarAbsolute']);
		add_filter('revisionary_create_revision_redirect', [$this, 'fltCreateRevisionRedirect'], 10, 2);
		add_filter('revisionary_do_revision_notice', [$this, 'flt_do_revision_notice'], 10, 3);

		if (!defined('REVISIONARY_BEAVER_BUILDER_NO_DRAFT_PRIVATE_WORKAROUND')) {
			add_filter('get_post_metadata', [$this, 'flt_builder_metadata_fix_array_index'], 50, 5);
		}
    }

    function previewPostTypes($types) {
        // Beaver's native enablement gate rejects the revision post type, so
        // historical previews skip both native rendering and layout styles.
        if (!is_admin() && is_singular()) {
            $post = get_queried_object();
            if ($post instanceof WP_Post && wp_is_post_revision($post)
                && rvy_can_read_post($post->ID)
                && get_post_meta($post->ID, '_fl_builder_enabled', true)) {
                $types[] = 'revision';
            }
        }
        return array_values(array_unique($types));
    }

	function flt_builder_metadata_fix_array_index($meta_value, $object_id, $meta_key, $single, $meta_type) {
		if (!rvy_in_revision_workflow($object_id)) {
			return $meta_value;
		}

		if (!defined('REVISIONARY_BEAVER_BUILDER_DATA_WORKAROUND_ALL_STATUSES')) {
			if ($main_post_id = rvy_post_id($object_id)) {
				if ('publish' == get_post_field('post_status', $main_post_id)) {
					return $meta_value;
				}
			}
		}

		if (in_array($meta_key, ['_fl_builder_data', '_fl_builder_draft'])) {
			if (null !== $meta_value) {
				if ($single && is_array($meta_value)) {
					$meta_value = array_values($meta_value);
				}
			}
		}

		return $meta_value;
	}

	function flt_do_revision_notice($do_it, $revision, $published_post) {
        return $do_it && empty($_REQUEST['fl-builder-redirect']);						//phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }

	function fltAdminBarAbsolute($absolute) {
		return false;
	}

	function getBeaverUrlArgs() {
		return ['fl_builder' => ''];
	}

	function flt_edit_url($url, $post) {
		preg_match('/(https?)/', get_bloginfo('url'), $matches);

		$scheme = (isset($matches[1])) ? $matches[1] : false;

		$url = set_url_scheme(add_query_arg($this->getBeaverUrlArgs(), rvy_preview_url($post)), $scheme);

		return $url;
	}

	function fltPermalink($url, $post) {
		static $busy;

		if (!empty($busy) || is_admin()) {
			return $url;
		}

		$busy = true;

		if (rvy_in_revision_workflow($post)) {
			$url = rvy_preview_url($post);
		}

		$busy = false;

		return $url;
	}

	function flt_draft_caption($caption) {
		global $post;
		return $post && rvy_in_revision_workflow($post)
			? esc_html__('Update', 'revisionary-pro') : $caption;
	}

	function flt_review_caption($caption) {
		return $this->flt_publish_caption($caption);
	}

	function flt_publish_caption($caption) {
		global $post;
		if (!$post || !rvy_in_revision_workflow($post)) {
			return $caption;
		}

		$action = $this->workflowAction($post);
		if ('approve' === $action) {
			return rvy_approval_will_schedule($post) ? esc_html__('Schedule', 'revisionary-pro') : esc_html__('Approve', 'revisionary-pro');
		}
		if ('submit' === $action) {
			return pp_revisions_status_label('pending-revision', 'submit_short');
		}
		return esc_html__('Update', 'revisionary-pro');
	}

	function workflowAction($post) {
		if ($post && in_array($post->post_mime_type, ['draft-revision', 'pending-revision'], true)
			&& current_user_can('approve_revision', $post->ID)) {
			return 'approve';
		}
		if ($post && 'draft-revision' === $post->post_mime_type
			&& (is_content_administrator_rvy() || current_user_can('set_revision_pending-revision', $post->ID))) {
			return 'submit';
		}
		return 'update';
	}

	    /** Called after Beaver has committed this revision's native layout save. */
    static function completeWorkflowSave($post_id, $publish) {
        $post_id = absint($post_id);
        clean_post_cache($post_id);
        $post = get_post($post_id);
        if (!$post) { return; }
        if (!rvy_in_revision_workflow($post)) { return; }

        $can_edit = current_user_can('edit_post', $post_id);
        $can_approve = current_user_can('approve_revision', $post_id);
        $can_submit = is_content_administrator_rvy() || current_user_can('set_revision_pending-revision', $post_id);
        // Update must never submit or approve a revision.
        if (!$publish || !$can_edit) { return; }

        if ($can_approve && in_array($post->post_mime_type, ['draft-revision', 'pending-revision'], true)) {
            require_once dirname(REVISIONARY_FILE) . '/admin/revision-action_rvy.php';
            rvy_revision_approve($post_id);
            return;
        }
        $result = self::submitRevision($post_id);
        if (is_wp_error($result)) {
            // Fail the native save response visibly, rather than exiting as if submitted.
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }
    }

    /** Authorize every attempt, and treat an already submitted revision as success. */
    static function submitRevision($revision_id) {
        clean_post_cache($revision_id);
        $revision = get_post($revision_id);
        $can_edit = current_user_can('edit_post', $revision_id);
        $can_submit = is_content_administrator_rvy() || current_user_can('set_revision_pending-revision', $revision_id);
        if (!$revision || !rvy_in_revision_workflow($revision)
            || !in_array($revision->post_mime_type, ['draft-revision', 'pending-revision'], true)
            || !$can_edit || !$can_submit) {
            return new WP_Error('rvy_beaver_forbidden', __('You cannot submit this revision.', 'revisionary-pro'));
        }
        if ('pending-revision' === $revision->post_mime_type) {
            return true;
        }

        require_once dirname(REVISIONARY_FILE) . '/admin/revision-action_rvy.php';
        $result = rvy_revision_submit($revision_id);
        clean_post_cache($revision_id);
        $saved = get_post($revision_id);
        $verified = $saved && 'pending-revision' === $saved->post_mime_type
            && in_array($saved->post_status, ['draft', 'pending', 'pending-revision'], true);
        if (!$verified || false === $result || is_wp_error($result)) {
            return new WP_Error('rvy_beaver_submit_failed', __('The revision was saved, but could not be submitted.', 'revisionary-pro'));
        }
        return true;
    }

    /** Retain the nonce-protected endpoint for older editor sessions and safe retries. */
    function ajaxWorkflowTransition() {
        $revision_id = absint($_POST['revision_id'] ?? 0);
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!$revision_id || !wp_verify_nonce($nonce, 'rvy-beaver-transition:' . $revision_id)) {
            wp_send_json_error(['message' => __('Invalid revision editing session.', 'revisionary-pro')], 403);
        }
        $result = self::submitRevision($revision_id);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 'rvy_beaver_forbidden' === $result->get_error_code() ? 403 : 400);
        }
        wp_send_json_success(['url' => rvy_preview_url($revision_id)]);
    }

	function submissionRedirect() {
		if ($post_id = rvy_detect_post_id()) {
            if ($revision_status = rvy_in_revision_workflow($post_id)) {
				/* Redirect to Revisions preview screen after revision status change */
				?>

				<script type="text/javascript">
				/* <![CDATA[ */

				var rvyBBinitSave = false;
				var rvyBBisSaving = false;
				var rvyRedirectDone = false;
                var rvyBBApproval = false;
				var rvyBBConfiguredAction = <?php echo wp_json_encode($this->workflowAction(get_post($post_id))); ?>;
				var rvyBBWindows = [window];
				try {
					if (window.parent && window.parent !== window) {
						rvyBBWindows.push(window.parent);
					}
				} catch (e) {}

                // Native draft/review saves also close the builder. Only the
                // Publish action captioned Approve should show confirmation.
                rvyBBWindows.forEach(function(win) {
                    try {
                        win.document.addEventListener('click', function(event) {
                            var control = event.target.closest && event.target.closest('.fl-builder-publish-actions [data-action]');
                            if (control) {
                                var action = control.getAttribute('data-action');
                                rvyBBApproval = rvyBBConfiguredAction === 'approve' && action === 'publish';
                            }
                        }, true);
                    } catch (e) {}
                });

				function rvyBBFindElement(className) {
					for (var i = 0; i < rvyBBWindows.length; i++) {
						try {
							var found = rvyBBWindows[i].document.getElementsByClassName(className);
							if (found.length) {
								return { element: found[0], win: rvyBBWindows[i] };
							}
						} catch (e) {}
					}
					return null;
				}

				function rvyBBIsVisible(element) {
					if (!element || !element.getClientRects().length) {
						return false;
					}
					var style = element.ownerDocument.defaultView.getComputedStyle(element);
					return 'none' !== style.display && 'hidden' !== style.visibility && '0' !== style.opacity;
				}

				var rvyIntDetectStatusChange = setInterval(function() {
					var actionMask = rvyBBFindElement("fl-builder-publish-actions-click-away-mask");
					var actionMaskVisible = actionMask && rvyBBIsVisible(actionMask.element);

					if (! rvyBBinitSave) {
						if (actionMaskVisible) {
							rvyBBinitSave = true;
						}

					} else {
						if (! rvyBBisSaving) {
							if (!actionMaskVisible) {
								var doneButton = rvyBBFindElement("fl-builder-done-button");
								if (!doneButton || !rvyBBIsVisible(doneButton.element)) {
									rvyBBisSaving = true;
								}
							}
						} else {
							if (rvyRedirectDone) {
								return;
							}

							var builderBar = rvyBBFindElement("fl-builder-bar");

							if (!builderBar || builderBar.element.classList.contains('is-hidden')) {
								clearInterval(rvyIntDetectStatusChange);

									rvyRedirectDone = true;
									var redirectUrl = rvyBBApproval
                                        ? <?php echo wp_json_encode(add_query_arg('rvy_approval', 1, get_permalink(rvy_post_id($post_id)))); ?>
                                        : <?php echo wp_json_encode(add_query_arg('base_post', rvy_post_id($post_id), rvy_preview_url($post_id))); ?>;
                                    if (builderBar) { builderBar.win.location = redirectUrl; }
                                    else { window.location = redirectUrl; }
							}
						}
					}
				}, 100);

				/* ]]> */
				</script>

				<style>
				body.fl-builder-edit div.rvy_view_revision a.rvy_preview_linkspan {display: none;}
				<?php if ('update' === $this->workflowAction(get_post($post_id))) : ?>
				/* The native draft action already provides Update. Keep a second
				   control only when it can Submit or Approve this revision. */
				.fl-builder-publish-actions [data-action="publish"] {display: none !important;}
				<?php endif; ?>
				</style>

				<?php
			}
		}
	}

	function fltCreateRevisionRedirect($url, $post_id) {
        if (!empty($_REQUEST['front']) && !defined('PP_REVISIONS_BEAVER_BUILDER_NO_REDIRECT')) {		//phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$url = add_query_arg($this->getBeaverUrlArgs(), rvy_preview_url($post_id));
        }

        return $url;
    }

	function actRevisionQueueRowActions($actions, $post) {
		$bb = str_replace(' ', '&nbsp;', esc_html__('Beaver Builder', 'revisionary-pro'));
		
        $actions['beaver'] = sprintf(
            '<a href="%1$s" class="" title="%2$s" aria-label="%2$s">%3$s</a>',
            add_query_arg($this->getBeaverUrlArgs(), rvy_preview_url($post->ID)),
            $bb,
            $bb
        );

        return $actions;
    }

} // end RevisionaryBeaverBuilder class
