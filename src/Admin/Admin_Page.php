<?php
/**
 * Site admin screen.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Admin;

use Nexbrin\BuilderRelay\Cloud\Hosts;
use Nexbrin\BuilderRelay\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin page.
 */
class Admin_Page {

	/**
	 * Hook suffix.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'plugins_assets' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'menu_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BUILDER_RELAY_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Menu.
	 *
	 * @return void
	 */
	public function menu() {
		$cap = Capabilities::manage();

		$this->hook = add_menu_page(
			__( 'Builder Relay', 'builder-relay' ),
			__( 'Builder Relay', 'builder-relay' ),
			$cap,
			'builder-relay',
			array( $this, 'render' ),
			'dashicons-share-alt2',
			58
		);

		add_submenu_page(
			'builder-relay',
			__( 'Builder Relay', 'builder-relay' ),
			__( 'Settings', 'builder-relay' ),
			$cap,
			'builder-relay',
			array( $this, 'render' )
		);
	}

	/**
	 * Settings and Get Pro on this plugin’s Plugins row only.
	 *
	 * @param array<string, string> $links Existing links.
	 * @return array<string, string>
	 */
	public function action_links( $links ) {
		if ( ! is_array( $links ) ) {
			$links = array();
		}

		$settings = array(
			'settings' => sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=builder-relay' ) ),
				esc_html__( 'Settings', 'builder-relay' )
			),
		);

		$extra = array();
		if ( apply_filters( 'builder_relay_show_pro_teaser', true ) ) {
			$extra['get_pro'] = sprintf(
				'<a class="builder-relay-plugins-get-pro" href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=builder-relay-get-pro' ) ),
				esc_html__( 'Get Builder Relay Pro', 'builder-relay' )
			);
		}

		return $settings + $links + $extra;
	}

	/**
	 * Builder Relay submenu pills on every admin screen.
	 *
	 * @return void
	 */
	public static function menu_assets() {
		Assets::enqueue_menu_style();
	}

	/**
	 * Style the Get Pro action link on Plugins.php only.
	 *
	 * @param string $hook Hook.
	 * @return void
	 */
	public function plugins_assets( $hook ) {
		if ( 'plugins.php' !== $hook ) {
			return;
		}

		wp_register_style( 'builder-relay-plugins', false, array(), BUILDER_RELAY_VERSION );
		wp_enqueue_style( 'builder-relay-plugins' );
		wp_add_inline_style(
			'builder-relay-plugins',
			'.plugins .builder-relay-plugins-get-pro { color: #2271b1; font-weight: 600; }'
		);
	}

	/**
	 * Assets on this screen only.
	 *
	 * @param string $hook Hook.
	 * @return void
	 */
	public function assets( $hook ) {
		if ( $this->hook !== $hook ) {
			return;
		}

		$js      = BUILDER_RELAY_DIR . 'assets/admin/admin.js';
		$has_pro = defined( 'BUILDER_RELAY_PRO_VERSION' );

		Assets::enqueue_style();

		wp_enqueue_script(
			'builder-relay-admin',
			BUILDER_RELAY_URL . 'assets/admin/admin.js',
			array(),
			file_exists( $js ) ? (string) filemtime( $js ) : BUILDER_RELAY_VERSION,
			true
		);

		if ( $has_pro ) {
			/* translators: %s: Number of library items. */
			$library_updated = __( 'Library updated (%s item(s)). Gutenberg is in the inserter. Elementor and Beaver templates sync into those builders. Import is only for pages.', 'builder-relay' );
		} else {
			/* translators: %s: Number of library items. */
			$library_updated = __( 'Library updated (%s item(s)). Gutenberg patterns are in the inserter.', 'builder-relay' );
		}

		wp_localize_script(
			'builder-relay-admin',
			'builderRelayAdmin',
			array(
				'root'   => esc_url_raw( rest_url( 'builder-relay/v1/' ) ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
				'proUrl' => 'https://nexbrin.com',
				'i18n'   => array(
					'copied'           => __( 'Copied.', 'builder-relay' ),
					'working'          => __( 'Working…', 'builder-relay' ),
					'testing'          => __( 'Testing…', 'builder-relay' ),
					'saving'           => __( 'Saving…', 'builder-relay' ),
					'updating'         => __( 'Updating…', 'builder-relay' ),
					'removing'         => __( 'Removing…', 'builder-relay' ),
					'pinging'          => __( 'Pinging the remote site…', 'builder-relay' ),
					'reachable'        => __( 'Reachable', 'builder-relay' ),
					'remoteSite'       => __( 'Remote site', 'builder-relay' ),
					/* translators: %s: Remote site name. */
					'testOk'           => __( 'Connection is reachable (%s).', 'builder-relay' ),
					'updated'          => __( 'Connection updated.', 'builder-relay' ),
					'removed'          => __( 'Connection removed.', 'builder-relay' ),
					'confirmRemove'    => __( 'Remove this connection? The other site will no longer appear in the inserter.', 'builder-relay' ),
					'connected'        => __( 'Connected. Refresh the library to load remote patterns.', 'builder-relay' ),
					'libraryUpdated'   => $library_updated,
					/* translators: %s: Number of templates still syncing. */
					'syncingTemplates' => __( 'Library listed. Syncing %s template(s) in the background…', 'builder-relay' ),
					'templatesSynced'  => __( 'Template sync finished.', 'builder-relay' ),
					'refreshThisSite'  => __( 'Refresh this site', 'builder-relay' ),
					'settingsSaved'    => __( 'Settings saved.', 'builder-relay' ),
					'exportReady'      => __( 'Export ready.', 'builder-relay' ),
					'chooseFile'       => __( 'Choose a JSON package first.', 'builder-relay' ),
					'invalidJson'      => __( 'That file is not valid JSON.', 'builder-relay' ),
					/* translators: %s: Number of imported items. */
					'imported'         => __( 'Imported %s item(s).', 'builder-relay' ),
					'importErrors'     => __( 'Import finished with errors.', 'builder-relay' ),
					'importFailed'     => __( 'Import failed.', 'builder-relay' ),
					'requestFailed'    => __( 'Request failed.', 'builder-relay' ),
					'badResponse'      => __( 'The site returned an unexpected response.', 'builder-relay' ),
					'emptyConnections' => __( 'No remote connection yet. Create a pairing code on the source site, then add it here.', 'builder-relay' ),
					'emptyLibrary'     => __( 'No remote items yet. Refresh after you add a connection.', 'builder-relay' ),
					'emptyActivity'    => __( 'No activity yet.', 'builder-relay' ),
					'siteCol'          => __( 'Site', 'builder-relay' ),
					'directionCol'     => __( 'Direction', 'builder-relay' ),
					'statusCol'        => __( 'Status', 'builder-relay' ),
					'titleCol'         => __( 'Title', 'builder-relay' ),
					'typeCol'          => __( 'Type', 'builder-relay' ),
					'whenCol'          => __( 'When', 'builder-relay' ),
					'levelCol'         => __( 'Level', 'builder-relay' ),
					'messageCol'       => __( 'Message', 'builder-relay' ),
					'active'           => __( 'Active', 'builder-relay' ),
					'paused'           => __( 'Paused', 'builder-relay' ),
					/* translators: %s: Timestamp. */
					'lastOk'           => __( 'Last OK %s', 'builder-relay' ),
					'test'             => __( 'Test', 'builder-relay' ),
					'pause'            => __( 'Pause', 'builder-relay' ),
					'resume'           => __( 'Resume', 'builder-relay' ),
					'bothWays'         => __( 'Both ways', 'builder-relay' ),
					'remove'           => __( 'Remove', 'builder-relay' ),
					'importItem'       => __( 'Import page', 'builder-relay' ),
					'importedPage'     => __( 'Imported', 'builder-relay' ),
					'inLibrary'        => __( 'In library', 'builder-relay' ),
					'searchLibrary'    => __( 'Search title or site…', 'builder-relay' ),
					'filterAll'        => __( 'All', 'builder-relay' ),
					'filterPages'      => __( 'Pages', 'builder-relay' ),
					'filterGutenberg'  => __( 'Gutenberg', 'builder-relay' ),
					'filterElementor'  => __( 'Elementor', 'builder-relay' ),
					'filterBeaver'     => __( 'Beaver', 'builder-relay' ),
					'familyPages'      => __( 'Pages to import', 'builder-relay' ),
					'familyGutenberg'  => __( 'Gutenberg', 'builder-relay' ),
					'familyElementor'  => __( 'Elementor', 'builder-relay' ),
					'familyBeaver'     => __( 'Beaver Builder', 'builder-relay' ),
					'kindBlock'        => __( 'Block', 'builder-relay' ),
					'kindPage'         => __( 'Page', 'builder-relay' ),
					'kindElPage'       => __( 'Page template', 'builder-relay' ),
					'kindSection'      => __( 'Section', 'builder-relay' ),
					'kindContainer'    => __( 'Container', 'builder-relay' ),
					'kindBeaverPage'   => __( 'Beaver page', 'builder-relay' ),
					'unknownSite'      => __( 'Remote site', 'builder-relay' ),
					'noLibraryMatch'   => __( 'No items match that search or filter.', 'builder-relay' ),
					'summarySites'     => __( 'site(s)', 'builder-relay' ),
					'summaryItems'     => __( 'item(s)', 'builder-relay' ),
					'summaryPages'     => __( 'page(s) to import', 'builder-relay' ),
					'showingLabel'     => __( 'showing', 'builder-relay' ),
					/* translators: %s: Item count. */
					'itemCount'        => __( '%s item(s)', 'builder-relay' ),
					'giveCode'         => __( 'Give this code to the other site:', 'builder-relay' ),
					/* translators: 1: Minutes until expiry, 2: Site URL. */
					'expiresIn'        => __( 'Expires in %1$s minutes. This site: %2$s', 'builder-relay' ),
					'copyCode'         => __( 'Copy code', 'builder-relay' ),
					/* translators: %s: Site UUID. */
					'siteId'           => __( 'Site ID %s', 'builder-relay' ),
					/* translators: %s: Pairing code. */
					'pairingExtra'     => __( ' Pairing code for the other site: %s', 'builder-relay' ),
				),
			)
		);
	}

	/**
	 * Render shell. JS fills the sections.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! Capabilities::current_user_can_manage() ) {
			return;
		}

		$has_pro = defined( 'BUILDER_RELAY_PRO_VERSION' );
		?>
		<div class="wrap builder-relay-wrap">
			<h1><?php esc_html_e( 'Builder Relay', 'builder-relay' ); ?></h1>
			<p class="builder-relay-lede">
				<?php
				echo esc_html(
					apply_filters(
						'builder_relay_admin_lede',
						__( 'Share Gutenberg block patterns and synced blocks with other WordPress sites. No account required.', 'builder-relay' )
					)
				);
				?>
			</p>

			<div id="builder-relay-notice" class="notice" hidden></div>

			<?php
			/**
			 * Extra cards on this screen (Pro Cloud connect).
			 */
			do_action( 'builder_relay_admin_after_intro' );
			?>

			<nav class="builder-relay-tabs" role="tablist">
				<button type="button" class="button button-primary" data-tab="connections" aria-selected="true"><?php esc_html_e( 'Connections', 'builder-relay' ); ?></button>
				<button type="button" class="button" data-tab="library"><?php esc_html_e( 'Library', 'builder-relay' ); ?></button>
				<button type="button" class="button" data-tab="settings"><?php esc_html_e( 'Settings', 'builder-relay' ); ?></button>
				<button type="button" class="button" data-tab="files"><?php esc_html_e( 'Files', 'builder-relay' ); ?></button>
				<button type="button" class="button" data-tab="activity"><?php esc_html_e( 'Activity', 'builder-relay' ); ?></button>
			</nav>

			<section class="builder-relay-panel" data-panel="connections">
				<div class="builder-relay-grid">
					<div class="builder-relay-card">
						<h2><?php esc_html_e( 'Serve a pairing code', 'builder-relay' ); ?></h2>
						<p><?php esc_html_e( 'On the site that owns the patterns, create a code. Enter it on the other site within 30 minutes.', 'builder-relay' ); ?></p>
						<p>
							<button type="button" class="button button-primary" id="br-create-code"><?php esc_html_e( 'Create pairing code', 'builder-relay' ); ?></button>
						</p>
						<div id="br-pairing-result" hidden></div>
					</div>
					<div class="builder-relay-card">
						<h2><?php esc_html_e( 'Receive from another site', 'builder-relay' ); ?></h2>
						<p><?php esc_html_e( 'Enter the source site URL and the pairing code it generated.', 'builder-relay' ); ?></p>
						<p>
							<label for="br-remote-url"><?php esc_html_e( 'Source site URL', 'builder-relay' ); ?></label><br />
							<input type="url" class="regular-text" id="br-remote-url" placeholder="https://example.com/" />
						</p>
						<p>
							<label for="br-pairing-code"><?php esc_html_e( 'Pairing code', 'builder-relay' ); ?></label><br />
							<input type="text" class="regular-text" id="br-pairing-code" maxlength="16" autocomplete="off" />
						</p>
						<p>
							<button type="button" class="button button-primary" id="br-add-connection"><?php esc_html_e( 'Add connection', 'builder-relay' ); ?></button>
						</p>
					</div>
				</div>
				<?php
				Cloud_Cards::render();
				Pro_Cards::render();
				?>

				<div class="builder-relay-card">
					<h2><?php esc_html_e( 'This site', 'builder-relay' ); ?></h2>
					<p id="br-status" class="builder-relay-muted"><?php esc_html_e( 'Loading…', 'builder-relay' ); ?></p>
					<h2><?php esc_html_e( 'Connections', 'builder-relay' ); ?></h2>
					<div id="br-connections"></div>
				</div>
			</section>

			<section class="builder-relay-panel" data-panel="library" hidden>
				<div class="builder-relay-card">
					<h2><?php echo $has_pro ? esc_html__( 'Remote library', 'builder-relay' ) : esc_html__( 'Remote Gutenberg library', 'builder-relay' ); ?></h2>
					<p>
						<?php
						if ( $has_pro ) {
							esc_html_e( 'Refresh library updates every enabled pair. Use Refresh this site on a card to update only that pair. Gutenberg, Elementor, and Beaver templates land in those libraries. Import a page only when you want a real page on this site.', 'builder-relay' );
						} else {
							esc_html_e( 'Refresh pulls patterns from the paired site into this site’s block inserter (category: Builder Relay). Import copies a pattern onto this site as a synced block.', 'builder-relay' );
						}
						?>
					</p>
					<p>
						<button type="button" class="button button-primary" id="br-refresh"><?php esc_html_e( 'Refresh library', 'builder-relay' ); ?></button>
					</p>
					<div class="builder-relay-library-toolbar">
						<label class="screen-reader-text" for="br-library-search"><?php esc_html_e( 'Search library', 'builder-relay' ); ?></label>
						<input type="search" class="regular-text" id="br-library-search" placeholder="<?php esc_attr_e( 'Search title or site…', 'builder-relay' ); ?>" />
						<?php if ( $has_pro ) : ?>
						<div class="builder-relay-filters" role="group" aria-label="<?php esc_attr_e( 'Filter library', 'builder-relay' ); ?>">
							<button type="button" class="button button-primary" data-library-filter="all" aria-pressed="true"><?php esc_html_e( 'All', 'builder-relay' ); ?></button>
							<button type="button" class="button" data-library-filter="pages" aria-pressed="false"><?php esc_html_e( 'Pages', 'builder-relay' ); ?></button>
							<button type="button" class="button" data-library-filter="gutenberg" aria-pressed="false"><?php esc_html_e( 'Gutenberg', 'builder-relay' ); ?></button>
							<button type="button" class="button" data-library-filter="elementor" aria-pressed="false"><?php esc_html_e( 'Elementor', 'builder-relay' ); ?></button>
							<button type="button" class="button" data-library-filter="beaver" aria-pressed="false"><?php esc_html_e( 'Beaver', 'builder-relay' ); ?></button>
						</div>
						<?php endif; ?>
					</div>
					<div id="br-library-summary" class="builder-relay-stats" hidden></div>
					<div id="br-library"></div>
				</div>
			</section>

			<section class="builder-relay-panel" data-panel="settings" hidden>
				<div class="builder-relay-card">
					<h2><?php esc_html_e( 'Sync switches', 'builder-relay' ); ?></h2>
					<p><?php esc_html_e( 'These are operational controls, not paid locks. Turning them off pauses sharing until you turn them back on.', 'builder-relay' ); ?></p>
					<p>
						<label>
							<input type="checkbox" id="br-serve" />
							<?php
							echo $has_pro
								? esc_html__( 'Serve this site’s library to paired sites', 'builder-relay' )
								: esc_html__( 'Serve this site’s Gutenberg library to the paired site', 'builder-relay' );
							?>
						</label>
					</p>
					<p>
						<label>
							<input type="checkbox" id="br-receive" />
							<?php
							echo $has_pro
								? esc_html__( 'Receive remote libraries on this site', 'builder-relay' )
								: esc_html__( 'Receive a remote Gutenberg library on this site', 'builder-relay' );
							?>
						</label>
					</p>
					<p>
						<label>
							<input type="checkbox" id="br-auto-refresh" />
							<?php esc_html_e( 'Refresh paired libraries once a day (WordPress cron)', 'builder-relay' ); ?>
						</label>
					</p>
					<p class="description"><?php esc_html_e( 'Daily refresh uses the same rules as Refresh library: templates update automatically; pages still wait for Import. Turn this off if you only want a manual refresh.', 'builder-relay' ); ?></p>
					<p>
						<button type="button" class="button button-primary" id="br-save-settings"><?php esc_html_e( 'Save settings', 'builder-relay' ); ?></button>
					</p>
				</div>

				<div class="builder-relay-card">
					<h2><?php esc_html_e( 'Nexbrin Cloud hosts', 'builder-relay' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Cloud API, app, Privacy Policy, and Terms URLs are set by the plugin (API/app follow WP_ENVIRONMENT_TYPE). They cannot be edited here. Gutenberg pairing between two WordPress sites does not use these hosts.', 'builder-relay' ); ?>
					</p>
					<?php
					$cloud_urls = array(
						'br-cloud-api'     => array(
							'label' => __( 'Cloud API URL', 'builder-relay' ),
							'url'   => Hosts::api_base_url(),
						),
						'br-cloud-app'     => array(
							'label' => __( 'Cloud app URL', 'builder-relay' ),
							'url'   => Hosts::app_url(),
						),
						'br-cloud-privacy' => array(
							'label' => __( 'Privacy Policy URL', 'builder-relay' ),
							'url'   => Hosts::privacy_policy_url(),
						),
						'br-cloud-terms'   => array(
							'label' => __( 'Terms of Service URL', 'builder-relay' ),
							'url'   => Hosts::terms_url(),
						),
					);
					foreach ( $cloud_urls as $field_id => $row ) :
						?>
						<p>
							<label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $row['label'] ); ?></label><br />
							<input
								type="url"
								class="regular-text builder-relay-readonly-url"
								id="<?php echo esc_attr( $field_id ); ?>"
								value="<?php echo esc_attr( $row['url'] ); ?>"
								readonly
							/>
						</p>
					<?php endforeach; ?>
				</div>
			</section>

			<section class="builder-relay-panel" data-panel="files" hidden>
				<div class="builder-relay-card">
					<h2><?php esc_html_e( 'Export a local synced block', 'builder-relay' ); ?></h2>
					<p><?php esc_html_e( 'Enter the ID of a reusable / synced block (wp_block) on this site.', 'builder-relay' ); ?></p>
					<p>
						<label for="br-export-id"><?php esc_html_e( 'Block ID', 'builder-relay' ); ?></label><br />
						<input type="number" id="br-export-id" min="1" class="small-text" />
						<button type="button" class="button" id="br-export"><?php esc_html_e( 'Download JSON', 'builder-relay' ); ?></button>
					</p>
				</div>
				<div class="builder-relay-card">
					<h2><?php esc_html_e( 'Import a Builder Relay package', 'builder-relay' ); ?></h2>
					<p>
						<label for="br-import-file"><?php esc_html_e( 'JSON file', 'builder-relay' ); ?></label><br />
						<input type="file" id="br-import-file" accept="application/json,.json" />
					</p>
					<p>
						<button type="button" class="button button-primary" id="br-import"><?php esc_html_e( 'Import package', 'builder-relay' ); ?></button>
					</p>
				</div>
			</section>

			<section class="builder-relay-panel" data-panel="activity" hidden>
				<div class="builder-relay-card">
					<h2><?php esc_html_e( 'Recent activity', 'builder-relay' ); ?></h2>
					<p><?php esc_html_e( 'Tokens and passwords are never stored in this log.', 'builder-relay' ); ?></p>
					<div id="br-activity"></div>
				</div>
			</section>
		</div>
		<?php
	}
}
