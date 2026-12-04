<?php
// admin modal notices
class EM_Admin_Modals {
	
	public static $output_js = false;
	
	const PROMO_ENDS = 1791183600; // 2026-10-05 07:00:00 UTC, when the saved-card and comeback offers end
	const FLASH_SALE_ENDS = 1791183600; // 2026-10-05 07:00:00 UTC, when the Go Pro flash sale shown to sites without Pro ends
	const HUNT_ENDS = 1794477600; // 2026-11-12 10:00:00 UTC, so Wednesday November 11 holds through Hawaii; the sale ends then and the hunt itself runs to November 30
	const CYBER_ENDS = 1796806800; // 2026-12-09 09:00:00 UTC, when the Cyber Week sale ends
	const CYBER_NOTICE = 'cyber-2026';
	const UPDATE_MODAL = 'update-7-5';
	
	/** Dated so a new offer window is not hidden by a dismissal of the previous one. */
	public static function promo_notice_name() {
		return 'expired-promo-' . static::PROMO_ENDS;
	}
	
	public static function autorenew_notice_name() {
		return 'autorenew-promo-' . static::PROMO_ENDS;
	}
	
	public static function init() {
		add_filter('admin_enqueue_scripts', 'EM_Admin_Modals::admin_enqueue_scripts', 100);
		add_filter('wp_ajax_em-admin-popup-modal', 'EM_Admin_Modals::ajax');
		add_filter('em_admin_notice_review-nudge_message', 'EM_Admin_Modals::review_notice');
		//add_filter('em_admin_notice_newsletter-signup_message', 'EM_Admin_Modals::newsletter_notice');
		if( time() < static::FLASH_SALE_ENDS ) {
			add_filter( 'em_admin_notice_promo-popup_message', 'EM_Admin_Modals::promo_notice' );
		}
		if( time() < static::HUNT_ENDS ) {
			add_filter( 'em_admin_notice_security-hunt_message', 'EM_Admin_Modals::hunt_notice' );
		}
		if( time() < static::CYBER_ENDS ) {
			add_filter( 'em_admin_notice_' . static::CYBER_NOTICE . '_message', 'EM_Admin_Modals::cyber_notice' );
		}
		add_filter( 'em_admin_notice_' . static::UPDATE_MODAL . '_message', 'EM_Admin_Modals::update_notice' );
		add_filter( 'em_admin_notice_expired-reminder_message', 'EM_Admin_Modals::expired_reminder_notice' );
		add_filter( 'em_admin_notice_expiry-reminder_message', 'EM_Admin_Modals::expiry_reminder_notice' );
		add_filter( 'em_admin_notice_' . static::promo_notice_name() . '_message', 'EM_Admin_Modals::expired_promo_notice' );
		add_filter( 'em_admin_notice_' . static::autorenew_notice_name() . '_message', 'EM_Admin_Modals::autorenew_promo_notice' );
	}
	
	public static function admin_enqueue_scripts(){
		if( !current_user_can('update_plugins') ) return;
		// show modal
		$data = is_multisite() ? get_site_option('dbem_data') : em_get_option('dbem_data');
		if( !empty($data['admin-modals']) ){
			$show_plugin_pages = !empty($_REQUEST['post_type']) && \EM\Archetypes::is_valid_cpt( $_REQUEST['post_type'] );
			$show_plugin_pages = $show_plugin_pages || ( !empty($_REQUEST['post']) && \EM\Archetypes::is_valid_cpt( get_post_type( $_REQUEST['post'] ) ) );
			$show_network_admin = is_network_admin() && !empty($_REQUEST['page']) && preg_match('/^events\-manager\-/', $_REQUEST['page']);
			// show review nudge
			if( !empty($data['admin-modals']['review-nudge']) && $data['admin-modals']['review-nudge'] < time() ) {
				if( $show_plugin_pages || $show_network_admin ) {
					// check it hasn't been shown more than 3 times, if so revert it to a regular admin notice
					if( empty($data['admin-modals']['review-nudge-count']) ){
						$data['admin-modals']['review-nudge-count'] = 0;
					}
					if( $data['admin-modals']['review-nudge-count'] < 3 ) {
						// enqueue script and load popup action
						if ( ! wp_script_is( 'events-manager-admin' ) ) {
							EM_Scripts_and_Styles::admin_enqueue( true );
						}
						add_filter( 'admin_footer', 'EM_Admin_Modals::review_popup' );
						$data['admin-modals']['review-nudge-count']++;
						update_site_option('dbem_data', $data);
					}else{
						// move it into a regular admin notice and stop displaying
						unset($data['admin-modals']['review-nudge-count']);
						unset($data['admin-modals']['review-nudge']);
						update_site_option('dbem_data', $data);
						// notify user of new update
						$EM_Admin_Notice = new EM_Admin_Notice(array( 'name' => 'review-nudge', 'who' => 'admin', 'where' => 'plugin' ));
						EM_Admin_Notices::add($EM_Admin_Notice, is_multisite());
					}
				}
			}
			
			// show newsletter signup
			if( !empty($data['admin-modals']['newsletter-signup']) && $data['admin-modals']['newsletter-signup'] < time() ) {
				if( $show_plugin_pages || $show_network_admin ) {
					// check it hasn't been shown more than 3 times, if so revert it to a regular admin notice
					if( empty($data['admin-modals']['newsletter-signup-count']) ){
						$data['admin-modals']['newsletter-signup-count'] = 0;
					}
					if( $data['admin-modals']['newsletter-signup-count'] < 3 ) {
						// enqueue script and load popup action
						if ( ! wp_script_is( 'events-manager-admin' ) ) {
							EM_Scripts_and_Styles::admin_enqueue( true );
						}
						add_filter( 'admin_footer', 'EM_Admin_Modals::newsletter_popup' );
						$data['admin-modals']['newsletter-signup-count']++;
						update_site_option('dbem_data', $data);
					}else{
						// move it into a regular admin notice and stop displaying
						unset($data['admin-modals']['newsletter-signup-count']);
						unset($data['admin-modals']['newsletter-signup']);
						update_site_option('dbem_data', $data);
						// notify user of new update
						$EM_Admin_Notice = new EM_Admin_Notice(array( 'name' => 'newsletter-signup', 'who' => 'admin', 'where' => 'plugin' ));
						EM_Admin_Notices::add($EM_Admin_Notice, is_multisite());
					}
				}
			}
			
			// security hunt, held back a page load if the review nudge is already showing so two modals never stack
			$hunt_review_showing = has_filter( 'admin_footer', 'EM_Admin_Modals::review_popup' ) || has_filter( 'admin_footer', 'EM_Admin_Modals::newsletter_popup' );
			if( time() < static::HUNT_ENDS && !empty($data['admin-modals']['security-hunt']) && !$hunt_review_showing && !static::has_lifetime_license() ) {
				if( $show_plugin_pages || $show_network_admin ) {
					if( empty($data['admin-modals']['security-hunt-count']) ){
						$data['admin-modals']['security-hunt-count'] = 0;
					}
					if( $data['admin-modals']['security-hunt-count'] < 1 ) {
						if( !wp_script_is('events-manager-admin') ) EM_Scripts_and_Styles::admin_enqueue(true);
						add_filter('admin_footer', 'EM_Admin_Modals::hunt_popup');
						$data['admin-modals']['security-hunt-count']++;
						update_site_option('dbem_data', $data);
					}else{
						// move it into a regular admin notice and stop displaying
						unset($data['admin-modals']['security-hunt-count']);
						unset($data['admin-modals']['security-hunt']);
						update_site_option('dbem_data', $data);
						$EM_Admin_Notice = new EM_Admin_Notice(array( 'name' => 'security-hunt', 'who' => 'admin', 'where' => 'plugin' ));
						EM_Admin_Notices::add($EM_Admin_Notice, is_multisite());
					}
				}
			}
			
			// what's new in this version, shown once as a modal and then as a notice, and held back a page load if another modal is already showing
			$update_modal_blocked = $hunt_review_showing || has_filter( 'admin_footer', 'EM_Admin_Modals::hunt_popup' );
			if( !empty($data['admin-modals'][static::UPDATE_MODAL]) && !$update_modal_blocked ) {
				if( $show_plugin_pages || $show_network_admin ) {
					if( empty($data['admin-modals'][static::UPDATE_MODAL . '-count']) ){
						$data['admin-modals'][static::UPDATE_MODAL . '-count'] = 0;
					}
					if( $data['admin-modals'][static::UPDATE_MODAL . '-count'] < 1 ) {
						if( !wp_script_is('events-manager-admin') ) EM_Scripts_and_Styles::admin_enqueue(true);
						add_filter('admin_footer', 'EM_Admin_Modals::update_popup');
						$data['admin-modals'][static::UPDATE_MODAL . '-count']++;
						update_site_option('dbem_data', $data);
					}else{
						// move it into a regular admin notice and stop displaying
						unset($data['admin-modals'][static::UPDATE_MODAL . '-count']);
						unset($data['admin-modals'][static::UPDATE_MODAL]);
						update_site_option('dbem_data', $data);
						$EM_Admin_Notice = new EM_Admin_Notice(array( 'name' => static::UPDATE_MODAL, 'who' => 'admin', 'where' => 'plugin' ));
						EM_Admin_Notices::add($EM_Admin_Notice, is_multisite());
					}
				}
			}

			// Cyber Week sale, shown once as a modal and then as the banner, and held back a page load if another modal is already showing
			$cyber_modal_blocked = $update_modal_blocked || has_filter( 'admin_footer', 'EM_Admin_Modals::update_popup' );
			if( time() < static::CYBER_ENDS && !empty($data['admin-modals'][static::CYBER_NOTICE]) && !$cyber_modal_blocked && !static::has_lifetime_license() ) {
				if( $show_plugin_pages || $show_network_admin ) {
					if( empty($data['admin-modals'][static::CYBER_NOTICE . '-count']) ){
						$data['admin-modals'][static::CYBER_NOTICE . '-count'] = 0;
					}
					if( $data['admin-modals'][static::CYBER_NOTICE . '-count'] < 1 ) {
						if( !wp_script_is('events-manager-admin') ) EM_Scripts_and_Styles::admin_enqueue(true);
						add_filter('admin_footer', 'EM_Admin_Modals::cyber_popup');
						$data['admin-modals'][static::CYBER_NOTICE . '-count']++;
						update_site_option('dbem_data', $data);
					}else{
						// move it into the banner and stop displaying
						unset($data['admin-modals'][static::CYBER_NOTICE . '-count']);
						unset($data['admin-modals'][static::CYBER_NOTICE]);
						update_site_option('dbem_data', $data);
						$EM_Admin_Notice = new EM_Admin_Notice(array( 'name' => static::CYBER_NOTICE, 'who' => 'admin', 'where' => 'plugin' ));
						EM_Admin_Notices::add($EM_Admin_Notice, is_multisite());
					}
				}
			}

			// promo
			$pro_license_active = defined('EMP_VERSION');
			if( $pro_license_active ){
				$key = em_get_option('dbem_pro_api_key');
				//$has_lifetime_already = $key && date('Y', $key['until'] ?? time() ) === '2125';
			}
			if( !$pro_license_active && time() < static::FLASH_SALE_ENDS && !empty($data['admin-modals']['promo-popup']) ) {
				if( $data['admin-modals']['promo-popup'] && ($show_plugin_pages || $show_network_admin) ) {
					// enqueue script and load popup action
					if( empty($data['admin-modals']['promo-popup-count']) ){
						$data['admin-modals']['promo-popup-count'] = 0; // set to 1 to skip the modal and go straight to the notice
					}
					if( $data['admin-modals']['promo-popup-count'] < 1 ) {
						if( !wp_script_is('events-manager-admin') ) EM_Scripts_and_Styles::admin_enqueue(true);
						add_filter('admin_footer', 'EM_Admin_Modals::promo_popup');
						$data['admin-modals']['promo-popup-count']++;
						update_site_option('dbem_data', $data);
					}else{
						// move it into a regular admin notice and stop displaying
						unset($data['admin-modals']['promo-popup-count']);
						unset($data['admin-modals']['promo-popup']);
						update_site_option('dbem_data', $data);
						// notify user of new update
						$EM_Admin_Notice = new EM_Admin_Notice(array( 'name' => 'promo-popup', 'who' => 'admin', 'where' => 'plugin' ));
						EM_Admin_Notices::add($EM_Admin_Notice, is_multisite());
					}
				}
			}
		}
		
		// EM Pro License Expired Promo & Reminder
		$pro_license_active = defined('EMP_VERSION');
		$promo_time = static::PROMO_ENDS;
		if( $pro_license_active ){
			$key = em_get_option('dbem_pro_api_key');
			// add a promo for license
			$license_expired = empty($key['until']) || $key['until'] < time();
			if( $license_expired ) {
				if( time() < $promo_time && (int) EM_Options::get('license_expiry_promo', 0) !== $promo_time ) {
					EM_Options::set('license_expiry_promo', $promo_time);
					$EM_Admin_Notice = new EM_Admin_Notice(array( 'name' => static::promo_notice_name(), 'who' => 'admin', 'where' => 'all' ));
					EM_Admin_Notices::add($EM_Admin_Notice, is_multisite());
					EM_Options::remove('license_expired_reminder');
					EM_Admin_Notices::remove('expired-reminder');
				} elseif( time() > $promo_time ) {
					// promo over, remove data
					EM_Options::remove('license_expiry_promo');
					EM_Admin_Notices::remove( static::promo_notice_name() );
					if( !EM_Options::get('license_expired_reminder') ) {
						EM_Options::set('license_expired_reminder', true);
						$EM_Admin_Notice = new EM_Admin_Notice(array( 'name' => 'expired-reminder', 'who' => 'admin', 'where' => 'all' ));
						EM_Admin_Notices::add($EM_Admin_Notice, is_multisite());
						// remove others
						if ( EM_Options::get('license_expiry_promo') ) {
							EM_Options::remove( 'license_expiry_promo' );
							EM_Admin_Notices::remove( static::promo_notice_name() );
						}
						if ( EM_Options::get('license_expiry_reminder') ) {
							EM_Options::remove( 'license_expiry_reminder' );
							EM_Admin_Notices::remove('expiry-reminder');
						}
					}
				}
			}
			// add reminder for expiring
			if( !empty($key['until']) && !$license_expired ) {
				if( $key['until'] < strtotime('+14 days') ) {
					if( !EM_Options::get('license_expiry_reminder') ) {
						EM_Options::set('license_expiry_reminder', true);
						$EM_Admin_Notice = new EM_Admin_Notice(array( 'name' => 'expiry-reminder', 'who' => 'admin', 'where' => 'all' ));
						EM_Admin_Notices::add($EM_Admin_Notice, is_multisite());
						// reset others
						EM_Options::remove('license_expired_reminder');
						EM_Admin_Notices::remove('expired-reminder');
						EM_Options::remove('license_expiry_promo');
						EM_Admin_Notices::remove( static::promo_notice_name() );
					}
				} else {
					// remove all
					if ( EM_Options::get('license_expiry_reminder') ) {
						EM_Options::remove('license_expiry_reminder');
						EM_Admin_Notices::remove('expiry-reminder');
					}
					if ( EM_Options::get('license_expiry_promo') ) {
						EM_Options::remove( 'license_expiry_promo' );
						EM_Admin_Notices::remove( static::promo_notice_name() );
					}
					if ( EM_Options::get('license_expired_reminder') ) {
						EM_Options::remove( 'license_expired_reminder' );
						EM_Admin_Notices::remove('expired-reminder');
					}
				}
			}
			// saved-card offer for active licenses: 350 days or more left means a fresh purchase or renewal, and the last 14 days belong to the expiry reminder
			$autorenew_promo = !empty($key['until']) && !$license_expired && time() < static::PROMO_ENDS && $key['until'] >= strtotime('+14 days');
			if ( $autorenew_promo ) {
				if ( (int) EM_Options::get('license_autorenew_promo', 0) !== static::PROMO_ENDS ) {
					EM_Options::set('license_autorenew_promo', static::PROMO_ENDS);
					$EM_Admin_Notice = new EM_Admin_Notice(array( 'name' => static::autorenew_notice_name(), 'who' => 'admin', 'where' => 'plugin' ));
					EM_Admin_Notices::add($EM_Admin_Notice, is_multisite());
				}
			} elseif ( EM_Options::get('license_autorenew_promo', 0) ) {
				EM_Options::remove('license_autorenew_promo');
				EM_Admin_Notices::remove( static::autorenew_notice_name() );
			}
		}
	}
	
	public static function review_popup(){
		// check admin data and see if show data is still enabled
		?>
		<div class="em pixelbones em-modal <?php em_template_classes('search', 'search-advanced'); ?> em-admin-modal" id="em-review-nudge" data-nonce="<?php echo wp_create_nonce('em-review-nudge'); ?>">
			<div class="em-modal-popup">
				<header>
					<div class="em-modal-title"><?php esc_html_e('Enjoying Events Manager? Help Us Improve!', 'events-manager'); ?></div>
				</header>
				<div class="em-modal-content has-image">
					<div>
						<p><?php esc_html_e('Pardon the interruption... we hope you\'re enjoying Events Manager, and if so, we\'d really appreciate a positive review on the wordpress.org repository!', 'events-manager'); ?></p>
						<p><?php esc_html_e('Events Manager has been maintained, developed and supported for free since it was released in 2008, positive reviews are one that help us keep going.', 'events-manager'); ?></p>
						<p><?php esc_html_e('If you could spare a few minutes, we would appreciate it if you could please leave us a review.', 'events-manager'); ?></p>
					</div>
					<div class="image">
						<img src="<?php echo EM_DIR_URI . '/includes/images/star-halo.svg'; ?>" style="width:75%; opacity:0.7;">
						<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>">
					</div>
				</div><!-- content -->
				<footer class="em-submit-section input">
					<div>
						<button class="button button-secondary dismiss-modal"><?php esc_html_e('Dismiss Message', 'events-manager'); ?></button>
					</div>
					<div>
						<a href="https://wordpress.org/support/plugin/events-manager/reviews/?filter=5#new-topic-0" class="button button-primary input" target="_blank" style="margin:10px auto; --accent-color:#429543; --accent-color-hover:#429543;">
							Leave a Review
							<img src="<?php echo EM_DIR_URI . '/includes/images/five-stars.svg'; ?>" style="max-height:10px; width:50px; margin-left:5px;">
						</a>
					</div>
				</footer>
			</div><!-- modal -->
		</div>
		<?php
		static::output_js();
	}
	
	public static function review_notice(){
		ob_start();
		?>
		<div style="display: grid; grid-template-columns: 80px auto; grid-gap: 20px;">
			<div style="align-self: center; text-align: center; padding-left: 10px;">
				<img src="<?php echo EM_DIR_URI . '/includes/images/star-halo.svg'; ?>" style="width:75%; opacity:0.7;">
				<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>" style="width: 100%;">
			</div>
			<div>
				<p><?php esc_html_e('Pardon the interruption... we hope you\'re enjoying Events Manager, and if so, we\'d really appreciate a positive review on the wordpress.org repository!', 'events-manager'); ?></p>
				<p>
					<?php esc_html_e('Events Manager has been maintained, developed and supported for free since it was released in 2008, positive reviews are one that help us keep going.', 'events-manager'); ?>
					<?php esc_html_e('If you could spare a few minutes, we would appreciate it if you could please leave us a review.', 'events-manager'); ?>
				</p>
				<a href="https://wordpress.org/support/plugin/events-manager/reviews/?filter=5#new-topic-0" class="button button-primary input" target="_blank" style="margin:10px 10px 10px 0; --accent-color:#429543; --accent-color-hover:#429543;">
					Leave a Review
					<img src="<?php echo EM_DIR_URI . '/includes/images/five-stars.svg'; ?>" style="max-height:10px; width:50px; margin-left:5px;">
				</a>
				<a href="<?php echo esc_url( admin_url('admin-ajax.php?action=em_dismiss_admin_notice&notice=review-nudge&redirect=1' ) ); ?>" class="button button-secondary" style="margin:10px 0;"><?php esc_html_e('Dismiss', 'events-manager'); ?></a>
			</div>
		</div><!-- content -->
		<?php
		return ob_get_clean();
	}
	
	public static function newsletter_popup(){
		// check admin data and see if show data is still enabled
		?>
		<div class="em pixelbones em-modal <?php em_template_classes('search', 'search-advanced'); ?> em-admin-modal" id="em-newsletter-signup" data-nonce="<?php echo wp_create_nonce('em-newsletter-signup'); ?>">
			<div class="em-modal-popup">
				<header>
					<a class="em-close-modal dismiss-modal" href="#"></a><!-- close modal -->
					<div class="em-modal-title"><?php esc_html_e('Subscribe to Our Newsletter', 'events-manager'); ?></div>
				</header>
				<div class="em-modal-content has-image">
					<div>
						<p><?php esc_html_e('Stay updated with the latest features, tips, and news about Events Manager!', 'events-manager'); ?></p>
						<p><?php esc_html_e('Subscribe to our newsletter to receive exclusive content, early access to new features, and helpful event management tips directly to your inbox.', 'events-manager'); ?></p>
						
						<form action="https://your-mailchimp-signup-url.com" method="post" id="mc-embedded-subscribe-form" name="mc-embedded-subscribe-form" class="validate" target="_blank">
							<div style="margin-bottom: 15px;">
								<label for="mce-EMAIL"><?php esc_html_e('Email Address', 'events-manager'); ?> <span class="asterisk">*</span></label>
								<input type="email" value="" name="EMAIL" class="required email" id="mce-EMAIL" style="width: 100%; padding: 8px; margin-top: 5px;">
							</div>
							<div style="margin-bottom: 15px;">
								<label for="mce-FNAME"><?php esc_html_e('First Name', 'events-manager'); ?></label>
								<input type="text" value="" name="FNAME" id="mce-FNAME" style="width: 100%; padding: 8px; margin-top: 5px;">
							</div>
							<!-- real people should not fill this in and expect good things - do not remove this or risk form bot signups-->
							<div style="position: absolute; left: -5000px;" aria-hidden="true"><input type="text" name="b_xxxxx_xxxxx" tabindex="-1" value=""></div>
							<div style="margin-top: 15px;">
								<input type="submit" value="<?php esc_attr_e('Subscribe', 'events-manager'); ?>" name="subscribe" id="mc-embedded-subscribe" class="button button-primary" style="--accent-color:#429543; --accent-color-hover:#429543;">
							</div>
						</form>
					</div>
					<div class="image">
						<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>">
					</div>
				</div><!-- content -->
				<footer class="em-submit-section input">
					<div>
						<button class="button button-secondary dismiss-modal"><?php esc_html_e('No Thanks', 'events-manager'); ?></button>
					</div>
					<div>
						<a href="<?php echo esc_url( em_utm_url( 'https://eventsmanagerpro.com/newsletter/', 'popup', 'newsletter' ) ); ?>" class="button button-secondary" target="_blank"><?php esc_html_e('Learn More', 'events-manager'); ?></a>
					</div>
				</footer>
			</div><!-- modal -->
		</div>
		<?php
		static::output_js();
	}
	
	public static function newsletter_notice(){
		ob_start();
		?>
		<div style="display: grid; grid-template-columns: 80px auto; grid-gap: 20px; margin: 15px 0;">
			<div style="text-align: center;  align-self: center; padding-left: 10px; padding-top:10px;">
				<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>" style="width: 100%;">
			</div>
			<div>
				<h3 style="margin: 0 0 5px; padding-bottom:0;"><?php esc_html_e('Subscribe to Our Newsletter', 'events-manager'); ?></h3>
				<p><?php esc_html_e('Stay updated with the latest features, tips, and news about Events Manager by subscribing to our newsletter!', 'events-manager'); ?></p>
				<div>
					<a href="<?php echo esc_url( em_utm_url( 'https://eventsmanagerpro.com/newsletter/', 'notice', 'newsletter' ) ); ?>" class="button button-primary input" target="_blank" style="margin-right:10px; --accent-color:#429543; --accent-color-hover:#429543;"><?php esc_html_e('Subscribe Now', 'events-manager'); ?></a>
					<a href="<?php echo esc_url( admin_url('admin-ajax.php?action=em_dismiss_admin_notice&notice=newsletter-signup&redirect=1&nonce='. wp_create_nonce('em_dismiss_admin_noticenewsletter-signup'.get_current_user_id()) ) ); ?>" class="button button-secondary"><?php esc_html_e('Dismiss', 'events-manager'); ?></a>
				</div>
			</div>
		</div><!-- content -->
		<?php
		return ob_get_clean();
	}

	public static function promo_popup(){
		// check admin data and see if show data is still enabled
		?>
		<div class="em pixelbones em-modal <?php em_template_classes('search', 'search-advanced'); ?> em-admin-modal" id="em-promo-popup" data-nonce="<?php echo wp_create_nonce('em-promo-popup'); ?>">
			<div class="em-modal-popup">
				<header>
					<a class="em-close-modal dismiss-modal" href="#"></a><!-- close modal -->
					<div class="em-modal-title">Flash weekend sale, get up to 35% off!</div>
				</header>
				<div class="em-modal-content has-image" style="--font-size:16px;">
					<div>
						<p>For this weekend, get an extra discount on Events Manager Pro, with up to 35% off on some plans. Upgrade now to save! <a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/promo-gopro', 'popup', 'promo-gopro' ) ); ?>">learn more</a></p>
					</div>
					<div class="image">
						<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>">
					</div>
				</div><!-- content -->
				<footer class="em-submit-section input">
					<div>
						<a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/promo-gopro', 'popup', 'promo-gopro' ) ); ?>" class="button button-primary input" target="_blank" style="margin:10px auto; --accent-color:#429543; --accent-color-hover:#429543;">Go Pro</a>
					</div>
					<div>
						<button class="button button-secondary dismiss-modal">Dismiss Notice</button>
					</div>
				</footer>
			</div><!-- modal -->
		</div>
		<?php
		static::output_js();
	}
	
	public static function promo_notice(){
		// checked here rather than in init(), which runs before Pro has loaded
		if ( defined('EMP_VERSION') || time() >= static::FLASH_SALE_ENDS ) return '';
		$key = em_get_option('dbem_pro_api_key');
		ob_start();
		if ( empty($key) || date('Y', $key['until'] ?? time() ) !== '2125' ) {
			?>
			<div style="display: grid; grid-template-columns: 80px auto; grid-gap: 20px; margin: 15px 0;">
				<div style="text-align: center;  align-self: start; padding-left: 10px; padding-top:10px;">
					<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>" style="width: 100%;">
				</div>
				<div>
					<h3 style="margin: 0 0 5px; padding-bottom:0;">Flash weekend sale, get up to 35% off!</h3>
					<p>For this weekend, get an extra discount on Events Manager Pro, with up to 35% off on some plans. Upgrade now to save! <a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/promo-gopro', 'notice', 'promo-gopro' ) ); ?>">learn more</a></p>
					<div>
						<a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/promo-gopro-n', 'notice', 'promo-gopro' ) ); ?>" class="button button-primary input" target="_blank" style="margin-right:10px; --accent-color:#429543; --accent-color-hover:#429543;">Go Pro!</a>
						<a href="<?php echo esc_url( admin_url('admin-ajax.php?action=em_dismiss_admin_notice&notice=promo-popup&redirect=1&nonce='. wp_create_nonce('em_dismiss_admin_noticepromo-popup'.get_current_user_id()) ) ); ?>" class="button button-secondary"><?php esc_html_e('Dismiss', 'events-manager'); ?></a>
					</div>
				</div>
			</div><!-- content -->
			<?php
		}
		return ob_get_clean();
	}
	
	public static function has_lifetime_license() {
		if ( !defined('EMP_VERSION') ) return false;
		$key = em_get_option('dbem_pro_api_key');
		return !empty($key['until']) && date('Y', $key['until']) === '2125';
	}
	
	/** Pro sites get a renew or upgrade link, everyone else goes to the Go Pro page. */
	public static function hunt_sale_link( $source = 'modal' ) {
		if ( defined('EMP_VERSION') ) {
			return array( 'url' => em_utm_url( 'https://eventsmanagerpro.com/gopro/', $source === 'modal' ? 'popup' : 'notice', 'hunt-sale-renew' ), 'label' => 'Renew or Upgrade' );
		}
		return array( 'url' => em_utm_url( 'https://eventsmanagerpro.com/gopro/', $source === 'modal' ? 'popup' : 'notice', 'hunt-sale-gopro' ), 'label' => 'Go Pro' );
	}
	
	public static function hunt_popup(){
		$sale = static::hunt_sale_link('modal');
		?>
		<div class="em pixelbones em-modal <?php em_template_classes('search', 'search-advanced'); ?> em-admin-modal" id="em-security-hunt" data-nonce="<?php echo wp_create_nonce('em-security-hunt'); ?>">
			<div class="em-modal-popup">
				<header>
					<a class="em-close-modal dismiss-modal" href="#"></a><!-- close modal -->
					<div class="em-modal-title">The Security Hunt Scoreboard is Live</div>
				</header>
				<div class="em-modal-content has-image" style="--font-size:16px;">
					<div>
						<p>We invited anyone with an AI to try and break Events Manager, and the security fixes in this update came from what they found. You can now see who's in the lead. The hunt runs until November 30, anyone can still enter, and whoever tops the scoreboard then wins a lifetime Events Manager Pro license.</p>
						<p>Our sale is also back until <strong>Wednesday, November 11</strong>, with <strong>up to 35% off Pro</strong> on new licenses, upgrades and renewals.</p>
					</div>
					<div class="image">
						<img src="<?php echo EM_DIR_URI . '/includes/images/hunt-promo.jpg'; ?>">
					</div>
				</div><!-- content -->
				<footer class="em-submit-section input">
					<div>
						<a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/hunt-rules-modal', 'popup', 'hunt-rules' ) ); ?>" class="button button-primary input" target="_blank" style="margin:10px 5px; --accent-color:#429543; --accent-color-hover:#429543;">See the Scoreboard</a>
						<a href="<?php echo esc_url( $sale['url'] ); ?>" class="button button-primary input" target="_blank" style="margin:10px 5px;"><?php echo esc_html( $sale['label'] ); ?></a>
					</div>
					<div>
						<button class="button button-secondary dismiss-modal">Dismiss Notice</button>
					</div>
				</footer>
			</div><!-- modal -->
		</div>
		<?php
		static::output_js();
	}
	
	public static function hunt_notice(){
		// checked here rather than in init(), which runs before Pro has loaded
		if ( time() >= static::HUNT_ENDS || static::has_lifetime_license() ) return '';
		$sale = static::hunt_sale_link('notice');
		ob_start();
		?>
		<div style="display: grid; grid-template-columns: 100px auto; grid-gap: 20px; margin: 15px 0;">
			<div style="text-align: center;  align-self: start;">
				<img src="<?php echo EM_DIR_URI . '/includes/images/hunt-promo.jpg'; ?>" style="width: 100%;">
			</div>
			<div>
				<h3 style="margin: 0 0 5px; padding-bottom:0;">The Security Hunt scoreboard is live</h3>
				<p>The security fixes in this update came from our AI security hunt, and you can now see who's in the lead. Our sale is also back until <strong>Wednesday, November 11</strong>, with <strong>up to 35% off Pro</strong>.</p>
				<div>
					<a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/hunt-rules-notice', 'notice', 'hunt-rules' ) ); ?>" class="button button-primary input" target="_blank" style="margin-right:10px; --accent-color:#429543; --accent-color-hover:#429543;">See the Scoreboard</a>
					<a href="<?php echo esc_url( $sale['url'] ); ?>" class="button button-primary input" target="_blank" style="margin-right:10px;"><?php echo esc_html( $sale['label'] ); ?></a>
					<a href="<?php echo esc_url( admin_url('admin-ajax.php?action=em_dismiss_admin_notice&notice=security-hunt&redirect=1&nonce='. wp_create_nonce('em_dismiss_admin_noticesecurity-hunt'.get_current_user_id()) ) ); ?>" class="button button-secondary"><?php esc_html_e('Dismiss', 'events-manager'); ?></a>
				</div>
			</div>
		</div><!-- content -->
		<?php
		return ob_get_clean();
	}
	
	/** The new features named in the update modal and notice, kept in one place so both say the same. */
	public static function update_features() {
		return array(
			'Migrate from The Events Calendar and keep your existing web addresses',
			'Import events, locations and organizers from a CSV file',
			'In-person, online and hybrid events, with virtual locations',
			'Spaces held for visitors while they complete the booking form',
			'Event organizers',
			'Translations included for over 90 languages',
			'A new Add-ons page under Events',
		);
	}
	
	public static function update_popup(){
		?>
		<div class="em pixelbones em-modal <?php em_template_classes('search', 'search-advanced'); ?> em-admin-modal" id="em-<?php echo esc_attr( static::UPDATE_MODAL ); ?>" data-nonce="<?php echo wp_create_nonce( 'em-' . static::UPDATE_MODAL ); ?>">
			<div class="em-modal-popup">
				<header>
					<a class="em-close-modal dismiss-modal" href="#"></a><!-- close modal -->
					<div class="em-modal-title">What's New in Events Manager 7.5</div>
				</header>
				<div class="em-modal-content has-image" style="--font-size:16px;">
					<div>
						<p>This is one of our biggest updates. Here is what it adds:</p>
						<ul style="list-style:disc; margin:0 0 15px 20px;">
							<?php foreach ( static::update_features() as $feature ) : ?>
							<li><?php echo esc_html( $feature ); ?></li>
							<?php endforeach; ?>
						</ul>
						<p>There is more on the way for Events Manager Pro over the coming days, including a payment page with payment links and moving bookings between events.</p>
					</div>
					<div class="image">
						<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>">
					</div>
				</div><!-- content -->
				<footer class="em-submit-section input">
					<div>
						<a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/em-7-5', 'popup', 'em-7-5' ) ); ?>" class="button button-primary input" target="_blank" style="margin:10px auto; --accent-color:#429543; --accent-color-hover:#429543;">Read the Announcement</a>
					</div>
					<div>
						<button class="button button-secondary dismiss-modal">Dismiss Notice</button>
					</div>
				</footer>
			</div><!-- modal -->
		</div>
		<?php
		static::output_js();
	}
	
	public static function update_notice(){
		ob_start();
		?>
		<div style="display: grid; grid-template-columns: 80px auto; grid-gap: 20px; margin: 15px 0;">
			<div style="text-align: center; align-self: start; padding-left: 10px; padding-top:10px;">
				<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>" style="width: 100%;">
			</div>
			<div>
				<h3 style="margin: 0 0 5px; padding-bottom:0;">What's new in Events Manager 7.5</h3>
				<p><?php echo esc_html( implode( '. ', static::update_features() ) ); ?>. There is more on the way for Events Manager Pro over the coming days.</p>
				<div>
					<a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/em-7-5', 'notice', 'em-7-5' ) ); ?>" class="button button-primary input" target="_blank" style="margin-right:10px; --accent-color:#429543; --accent-color-hover:#429543;">Read the Announcement</a>
					<a href="<?php echo esc_url( admin_url('admin-ajax.php?action=em_dismiss_admin_notice&notice=' . static::UPDATE_MODAL . '&redirect=1&nonce='. wp_create_nonce('em_dismiss_admin_notice' . static::UPDATE_MODAL . get_current_user_id()) ) ); ?>" class="button button-secondary"><?php esc_html_e('Dismiss', 'events-manager'); ?></a>
				</div>
			</div>
		</div><!-- content -->
		<?php
		return ob_get_clean();
	}
	
	public static function cyber_popup(){
		$id = 'em-' . static::CYBER_NOTICE;
		?>
		<style>
			#<?php echo esc_attr( $id ); ?> .em-modal-popup { background-color:#000 !important; color:#e0e0e0; }
			#<?php echo esc_attr( $id ); ?> .em-modal-popup header { border-bottom:3px solid #429543; }
			#<?php echo esc_attr( $id ); ?> .em-modal-popup footer { border-top-color:#333 !important; }
			#<?php echo esc_attr( $id ); ?> .em-modal-title, #<?php echo esc_attr( $id ); ?> strong { color:#fff !important; }
			#<?php echo esc_attr( $id ); ?> .em-modal-content p { color:#e0e0e0; }
			#<?php echo esc_attr( $id ); ?> .em-modal-content a { color:#6fcf70 !important; }
			#<?php echo esc_attr( $id ); ?> a.em-close-modal { filter:invert(1); }
			#<?php echo esc_attr( $id ); ?> button.dismiss-modal { background:transparent; color:#fff; border-color:#8c8f94; }
			#<?php echo esc_attr( $id ); ?> button.dismiss-modal:hover, #<?php echo esc_attr( $id ); ?> button.dismiss-modal:focus { background:#1d2327; color:#fff; border-color:#fff; }
		</style>
		<div class="em pixelbones em-modal <?php em_template_classes('search', 'search-advanced'); ?> em-admin-modal" id="<?php echo esc_attr( $id ); ?>" data-nonce="<?php echo wp_create_nonce( $id ); ?>">
			<div class="em-modal-popup">
				<header>
					<a class="em-close-modal dismiss-modal" href="#"></a><!-- close modal -->
					<div class="em-modal-title">Cyber Week: Up to 35% Off and Lifetime Licenses</div>
				</header>
				<div class="em-modal-content has-image" style="--font-size:16px;">
					<div>
						<p>Our Black Friday sale is back for Cyber Week until <strong>Wednesday, December 9</strong> at 09:00 UTC, with <strong>up to 35% off Events Manager Pro and Pro Plus</strong> and up to 40% off the I/O and Connect add-ons.</p>
						<p><strong>Lifetime licenses are back too</strong>, one payment with no renewals, in limited numbers while they last.</p>
						<p>Already have a license? <a href="<?php echo esc_url( em_utm_url( 'https://eventsmanagerpro.com/account/', 'popup', 'cyber-26-promo' ) ); ?>" target="_blank">Log in</a> before you check out and the time left on it is taken into account when you upgrade, add sites or move to a lifetime license.</p>
					</div>
					<div class="image">
						<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>">
					</div>
				</div><!-- content -->
				<footer class="em-submit-section input">
					<div>
						<a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/bf-26-promo', 'popup', 'cyber-26-promo' ) ); ?>" class="button button-primary input" target="_blank" style="margin:10px auto; --accent-color:#429543; --accent-color-hover:#429543;">See the Cyber Week Deals</a>
					</div>
					<div>
						<button class="button button-secondary dismiss-modal">Dismiss Notice</button>
					</div>
				</footer>
			</div><!-- modal -->
		</div>
		<?php
		static::output_js();
	}

	public static function cyber_notice(){
		// checked here rather than in init(), which runs before Pro has loaded
		if ( time() >= static::CYBER_ENDS || static::has_lifetime_license() ) return '';
		$id = 'notice-' . static::CYBER_NOTICE;
		ob_start();
		?>
		<style>
			#<?php echo esc_attr( $id ); ?> { background:#000; color:#fff; border-color:#000; border-left-color:#429543; }
			#<?php echo esc_attr( $id ); ?> h3 { color:#fff; }
			#<?php echo esc_attr( $id ); ?> p { color:#e0e0e0; }
			#<?php echo esc_attr( $id ); ?> .notice-dismiss:before { color:#fff; }
			#<?php echo esc_attr( $id ); ?> .em-cyber-dismiss { background:transparent; color:#fff; border-color:#8c8f94; }
			#<?php echo esc_attr( $id ); ?> .em-cyber-dismiss:hover, #<?php echo esc_attr( $id ); ?> .em-cyber-dismiss:focus { background:#1d2327; color:#fff; border-color:#fff; }
		</style>
		<div style="display: grid; grid-template-columns: 80px auto; grid-gap: 20px; margin: 15px 0;">
			<div style="text-align: center; align-self: start; padding-left: 10px; padding-top:10px;">
				<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>" style="width: 100%;">
			</div>
			<div>
				<h3 style="margin: 0 0 5px; padding-bottom:0;">Cyber Week Sale</h3>
				<p>Our Black Friday sale is back for Cyber Week until Wednesday, December 9, with up to 35% off Events Manager Pro and Pro Plus, and lifetime licenses in limited numbers while they last.</p>
				<div>
					<a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/bf-26-promo', 'notice', 'cyber-26-promo' ) ); ?>" class="button button-primary input" target="_blank" style="margin-right:10px; --accent-color:#429543; --accent-color-hover:#429543;">See the Cyber Week Deals</a>
					<a href="<?php echo esc_url( admin_url('admin-ajax.php?action=em_dismiss_admin_notice&notice=' . static::CYBER_NOTICE . '&redirect=1&nonce='. wp_create_nonce('em_dismiss_admin_notice' . static::CYBER_NOTICE . get_current_user_id()) ) ); ?>" class="button button-secondary em-cyber-dismiss"><?php esc_html_e('Dismiss', 'events-manager'); ?></a>
				</div>
			</div>
		</div><!-- content -->
		<?php
		return ob_get_clean();
	}
	
	public static function expired_reminder_notice(){
		ob_start();
		?>
		<div style="display: grid; grid-template-columns: 80px auto; grid-gap: 20px;">
			<div style="text-align: center; padding-left: 10px; padding-top:10px;">
				<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>" style="width: 100%;">
			</div>
			<div>
				<h3>Events Manager Pro - License Expired</h3>
				<p>Your Pro license has expired, meaning you will not have access to our latest updates and Pro support. Please renew your license to get access to the latest features and our Pro support.</p>
				<p>We are regularly adding new features, don't miss out and renew now!</p>
				<a href="<?php echo esc_url( em_utm_url( 'https://eventsmanagerpro.com/gopro/', 'notice', 'renew' ) ); ?>" class="button button-primary input" target="_blank" style="margin-right:10px; --accent-color:#429543; --accent-color-hover:#429543;">Renew Now!</a>
			</div>
		</div><!-- content -->
		<?php
		return ob_get_clean();
	}
	
	public static function expiry_reminder_notice(){
		ob_start();
		$key = em_get_option('dbem_pro_api_key');
		$expiry_date = date('Y-m-d', $key['until']);
		?>
		<div style="display: grid; grid-template-columns: 80px auto; grid-gap: 20px;">
			<div style="text-align: center; padding-left: 10px; padding-top:10px;">
				<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>" style="width: 100%;">
			</div>
			<div>
				<h3>Events Manager Pro - Your License is Expiring Soon...</h3>
				<p>Your Pro license is expiring on <?php echo $expiry_date; ?>. By renewing on time, you maintain your current plan pricing and conditions.</p>
				<?php if ( time() < static::PROMO_ENDS ) : ?>
				<p>Save a payment method and enable automatic renewal from your account page before 5 October 2026 and your next renewal is 10% off. You can turn it off again at any time.</p>
				<?php else : ?>
				<p>Renew now to maintain access to our latest updates and Pro support, or enable automatic renewal from your account page so a renewal is never missed.</p>
				<?php endif; ?>
				<a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/notice-expiry', 'notice', 'renew' ) ); ?>" class="button button-primary input" target="_blank" style="margin-right:10px; --accent-color:#429543; --accent-color-hover:#429543;">Renew Now</a>
				<a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/notice-expiry', 'notice', 'autorenew' ) ); ?>" class="button button-secondary" target="_blank">Enable Automatic Renewal</a>
			</div>
		</div><!-- content -->
		<?php
		return ob_get_clean();
	}
	
	public static function autorenew_promo_notice(){
		$key = em_get_option('dbem_pro_api_key');
		$expiry_date = date_i18n( get_option('date_format'), $key['until'] );
		ob_start();
		?>
		<div style="display: grid; grid-template-columns: 80px auto; grid-gap: 20px;">
			<div style="text-align: center; padding-left: 10px; padding-top:10px;">
				<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>" style="width: 100%;">
			</div>
			<div>
				<h3>Events Manager Pro - Save 10% on Your Next Renewal</h3>
				<p>Your Pro license expires on <?php echo esc_html( $expiry_date ); ?>. Save a payment method and enable automatic renewal from your account page before 5 October 2026 and that renewal is 10% off. Your current plan pricing stays as it is, and you can turn automatic renewal off again at any time.</p>
				<a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/promo-autorenew', 'notice', 'autorenew' ) ); ?>" class="button button-primary input" target="_blank" style="margin-right:10px; --accent-color:#429543; --accent-color-hover:#429543;">Enable Automatic Renewal</a>
				<a href="<?php echo esc_url( admin_url('admin-ajax.php?action=em_dismiss_admin_notice&notice=' . static::autorenew_notice_name() . '&redirect=1&nonce='. wp_create_nonce('em_dismiss_admin_notice' . static::autorenew_notice_name() . get_current_user_id()) ) ); ?>" class="button button-secondary"><?php esc_html_e('Dismiss', 'events-manager'); ?></a>
			</div>
		</div><!-- content -->
		<?php
		return ob_get_clean();
	}
	
	public static function expired_promo_notice(){
		$key = em_get_option('dbem_pro_api_key');
		$never_activated = empty($key['until']);
		ob_start();
		?>
		<div style="display: grid; grid-template-columns: 80px auto; grid-gap: 20px;">
			<div style="text-align: center; padding-left: 10px; padding-top:10px;">
				<img src="<?php echo EM_DIR_URI . '/includes/images/events-manager.svg'; ?>" style="width: 100%;">
			</div>
			<div>
				<?php if ( $never_activated ) : ?>
				<h3>Events Manager Pro - Activate Your License</h3>
				<p>Your Pro license is not activated on this site, so it is not receiving Pro updates or support. Activate it from your account page, or if it has expired, renew before 5 October 2026 to keep your previous pricing.</p>
				<?php else : ?>
				<h3>Events Manager Pro - Keep Your Previous Pricing Until 5 October</h3>
				<p>Your Pro license has expired, so this site is not receiving Pro updates or support. Renew before 5 October 2026 and you keep your previous pricing rather than today's. Log in to your account to see your rate.</p>
				<p>Depending on your plan, your next renewal is 10% off by keeping automatic renewals enabled. You can turn it off from your account page at any time.</p>
				<?php endif; ?>
				<a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/promo-comeback', 'notice', 'comeback' ) ); ?>" class="button button-primary input" target="_blank" style="margin-right:10px; --accent-color:#429543; --accent-color-hover:#429543;">Renew Now</a>
				<a href="<?php echo esc_url( em_utm_url( 'https://pxlink.cc/promo-comeback', 'notice', 'comeback' ) ); ?>" class="button button-secondary" target="_blank">My Account</a>
			</div>
		</div><!-- content -->
		<?php
		return ob_get_clean();
	}
	
	public static function output_js(){
		if( !static::$output_js ){
			?>
			<script>
				jQuery(document).ready(function($){
					$('.em-admin-modal').each( function(){
						let modal = $(this);
						let ignore_event = false;
						openModal( modal );
						modal.on('em_modal_close', function(){
							// send AJAX to close
							if( ignore_event ) return false;
							$.post( EM.ajaxurl, { action : 'em-admin-popup-modal', 'dismiss':'close', 'modal':modal.attr('id'), 'nonce': modal.attr('data-nonce') });
						});
						modal.find('button.dismiss-modal').on('click', function(){
							// send AJAX to close
							ignore_event = true;
							closeModal(modal);
							$.post( EM.ajaxurl, { action : 'em-admin-popup-modal', 'dismiss':'button', 'modal':modal.attr('id'), 'nonce':modal.attr('data-nonce') });
						});
					});
				});
			</script>
			<?php
			static::$output_js = true;
		}
	}
	
	public static function ajax(){
		if( !empty($_REQUEST['modal']) && wp_verify_nonce($_REQUEST['nonce'], $_REQUEST['modal']) ){
			$action = sanitize_key( preg_replace('/^em\-/', '', $_REQUEST['modal']) );
			$data = is_multisite() ? get_site_option('dbem_data') : em_get_option('dbem_data');
			if( $_REQUEST['dismiss'] == 'button' || ($data['admin-modals'][$action] ?? 0) === 2 ) {
				// disable the modal so it's not shown again
				unset($data['admin-modals'][$action]);
				if( !empty($data['admin-modals'][$action.'-count']) ) unset($data['admin-modals'][$action.'-count']);
				is_multisite() ? update_site_option('dbem_data', $data) : update_option('dbem_data', $data);
			}else{
				// limit popup to EM pages only
				$data['admin-modals'][$action] = 2;
				is_multisite() ? update_site_option('dbem_data', $data) : update_option('dbem_data', $data);
			}
		}
	}
}
EM_Admin_Modals::init();