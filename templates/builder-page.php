<?php
/**
 * Renders the email template builder screen.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap eb-wrap">

<div class="eb-app" id="eb-app">
	<div class="topbar">
	<div class="brand"><div class="mark">E</div><?php esc_html_e( 'Template Builder', 'easy-email-builder-lite' ); ?></div>
	<button class="btn icon" id="blockListBtn" title="<?php esc_attr_e( 'Block list', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Block list', 'easy-email-builder-lite' ); ?>">
		<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#171B21" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 12h16M4 18h16"></path></svg>
	</button>
	<input class="tpl-name" id="tplName" value="" spellcheck="false" maxlength="200" aria-label="<?php esc_attr_e( 'Template name', 'easy-email-builder-lite' ); ?>">
	<div class="category-picker" id="categoryPicker">
		<input type="hidden" id="tplCategory" value="">
		<button type="button" class="category-button" id="categoryButton" aria-haspopup="listbox" aria-expanded="false">
			<span class="category-label"><?php esc_html_e( 'Category', 'easy-email-builder-lite' ); ?></span>
			<span class="category-value"></span>
			<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"></path></svg>
		</button>
	</div>
	<div class="topbar-spacer"></div>

	<div class="seg" id="viewToggle">
		<button data-view="desktop" class="active">
		<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="13" rx="1.5"></rect><path d="M8 21h8M12 17v4"></path></svg><?php esc_html_e( 'Desktop', 'easy-email-builder-lite' ); ?>
		</button>
		<button data-view="mobile">
		<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="2" width="10" height="20" rx="2"></rect><path d="M11 18h2"></path></svg><?php esc_html_e( 'Mobile', 'easy-email-builder-lite' ); ?>
		</button>
	</div>

	<div class="topbar-actions">
		<a class="btn" href="<?php echo esc_url( admin_url( 'admin.php?page=eeblite-templates' ) ); ?>">&larr; <?php esc_html_e( 'All templates', 'easy-email-builder-lite' ); ?></a>
		<button class="btn" id="templatesBtn" title="<?php esc_attr_e( 'Start from a ready-made template', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Start from a ready-made template', 'easy-email-builder-lite' ); ?>">
		<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"></rect><rect x="14" y="3" width="7" height="5" rx="1"></rect><rect x="14" y="12" width="7" height="9" rx="1"></rect><rect x="3" y="16" width="7" height="5" rx="1"></rect></svg>
		</button>
		<button class="btn icon" id="undoBtn" title="<?php esc_attr_e( 'Undo', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Undo', 'easy-email-builder-lite' ); ?>">
		<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#171B21" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10h10a5 5 0 0 1 0 10H8"></path><path d="M8 5 3 10l5 5"></path></svg>
		</button>
		<button class="btn icon" id="redoBtn" title="<?php esc_attr_e( 'Redo', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Redo', 'easy-email-builder-lite' ); ?>">
		<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#171B21" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10H11a5 5 0 0 0 0 10h5"></path><path d="M16 5l5 5-5 5"></path></svg>
		</button>
		<button class="btn icon" id="designBtn" title="<?php esc_attr_e( 'Design', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Design', 'easy-email-builder-lite' ); ?>">
		<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#171B21" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82A1.65 1.65 0 0 0 3 13.09H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
		</button>
		<button class="btn icon" id="historyBtn" title="<?php esc_attr_e( 'History', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'History', 'easy-email-builder-lite' ); ?>">
		<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#171B21" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>
		</button>
		<button class="btn icon" id="previewBtn" title="<?php esc_attr_e( 'Preview', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Preview', 'easy-email-builder-lite' ); ?>">
		<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#171B21" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
		</button>
		<button class="btn" id="importHtmlBtn" title="<?php esc_attr_e( 'Import an HTML email', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Import an HTML email', 'easy-email-builder-lite' ); ?>">
		<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 4 3 12l5 8M16 4l5 8-5 8"></path></svg>
		</button>
		<button class="btn icon" id="exportBtn" title="<?php esc_attr_e( 'Export HTML', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Export HTML', 'easy-email-builder-lite' ); ?>">
		<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#171B21" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 15v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"></path><path d="M7 10l5 5 5-5"></path><path d="M12 15V3"></path></svg>
		</button>
		<button class="btn primary icon" id="saveBtn" title="<?php esc_attr_e( 'Save', 'easy-email-builder-lite' ); ?>" aria-label="<?php esc_attr_e( 'Save', 'easy-email-builder-lite' ); ?>">
		<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3h11l5 5v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"></path><path d="M7 21v-8h10v8"></path><path d="M7 3v5h9"></path></svg>
		</button>
	</div>
	</div>

	<div class="main">
	<aside class="panel panel-left" id="leftPanel">
		<div class="html-panel" id="htmlPanel" hidden></div>
		<div class="panel-section" data-group="content">
		<div class="panel-title-row"><p class="panel-title clickable"><?php esc_html_e( 'Content', 'easy-email-builder-lite' ); ?> <svg class="chev" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M6 9l6 6 6-6"/></svg></p></div>
		<div class="block-grid" id="libContent"></div>
		</div>
		<div class="panel-section" data-group="structure">
		<div class="panel-title-row"><p class="panel-title clickable"><?php esc_html_e( 'Structure', 'easy-email-builder-lite' ); ?> <svg class="chev" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M6 9l6 6 6-6"/></svg></p></div>
		<div class="block-grid" id="libStructure"></div>
		</div>
		<div class="panel-section" data-group="woo">
		<div class="panel-title-row"><p class="panel-title clickable"><?php esc_html_e( 'WooCommerce', 'easy-email-builder-lite' ); ?> <svg class="chev" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M6 9l6 6 6-6"/></svg></p></div>
		<div class="block-grid" id="libWoo"></div>
		</div>
		<div class="panel-section" data-group="saved" style="border-bottom:none;">
		<div class="panel-title-row"><p class="panel-title clickable"><?php esc_html_e( 'Saved & Global', 'easy-email-builder-lite' ); ?> <svg class="chev" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M6 9l6 6 6-6"/></svg></p></div>
		<div class="saved-list" id="savedList"></div>
		</div>
	</aside>

	<main class="canvas-wrap">
		<div class="canvas-shell" id="canvasShell">
		<div class="pro-item-summary" id="proSummary" role="status" hidden></div>
		<div class="email-frame" id="emailFrame">
			<div id="canvas"></div>
			<div class="drop-indicator" id="dropIndicator"></div>
		</div>
		</div>
	</main>

	<aside class="panel panel-right" id="settingsPanel">
		<div class="settings-empty"><?php esc_html_e( 'Select a block to edit its content, style, and advanced settings.', 'easy-email-builder-lite' ); ?></div>
	</aside>
	</div>
</div>

<div class="modal-overlay" id="designOverlay">
	<div class="modal">
	<div class="modal-head"><h3><?php esc_html_e( 'Design settings', 'easy-email-builder-lite' ); ?></h3><button data-close aria-label="<?php esc_attr_e( 'Close', 'easy-email-builder-lite' ); ?>">&times;</button></div>
	<div class="modal-body">
		<div class="field"><label><?php esc_html_e( 'Email content width', 'easy-email-builder-lite' ); ?></label>
		<select id="designWidth"><option value="600"><?php esc_html_e( '600px (standard)', 'easy-email-builder-lite' ); ?></option><option value="650"><?php esc_html_e( '650px', 'easy-email-builder-lite' ); ?></option><option value="700"><?php esc_html_e( '700px (wide)', 'easy-email-builder-lite' ); ?></option></select>
		</div>
		<div class="field"><label><?php esc_html_e( 'Base font family', 'easy-email-builder-lite' ); ?></label>
		<select id="designFont">
			<option value="Arial, Helvetica, sans-serif">Arial / Helvetica</option>
			<option value="Georgia, 'Times New Roman', serif">Georgia / Times</option>
			<option value="'Trebuchet MS', Tahoma, sans-serif">Trebuchet MS</option>
			<option value="Verdana, Geneva, sans-serif">Verdana</option>
			<option value="Tahoma, Geneva, sans-serif">Tahoma</option>
		</select>
		</div>
		<div class="field"><label><?php esc_html_e( 'Outer background color', 'easy-email-builder-lite' ); ?></label>
		<div class="color-swatch-row"><input type="color" id="designBg"><input type="text" id="designBgText"></div>
		</div>
		<div class="divider-line"></div>
		<div class="field"><label><?php esc_html_e( 'Custom CSS', 'easy-email-builder-lite' ); ?> <span class="pro-badge"><svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="8" height="8"><rect x="5" y="11" width="14" height="9" rx="1.5"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>PRO</span></label>
		<div class="custom-css-editor">
			<textarea id="designCss" class="code" disabled></textarea>
			<div class="pro-notice custom-css-pro-notice">
			<span class="pro-notice-icon"><svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="9" rx="1.5"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></span>
			<strong><?php esc_html_e( 'Pro feature', 'easy-email-builder-lite' ); ?></strong>
			<p><?php esc_html_e( 'Custom CSS is only available in the Pro version.', 'easy-email-builder-lite' ); ?></p>
			<a class="pro-notice-link" href="<?php echo esc_url( EEBLITE_UPGRADE_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Upgrade to Pro', 'easy-email-builder-lite' ); ?></a>
			</div>
		</div>
	</div>
	</div>
	<div class="modal-foot"><button class="btn primary" data-close><?php esc_html_e( 'Done', 'easy-email-builder-lite' ); ?></button></div>
	</div>
</div>

<div class="modal-overlay" id="historyOverlay">
	<div class="modal">
	<div class="modal-head"><h3><?php esc_html_e( 'Version history', 'easy-email-builder-lite' ); ?></h3><button data-close aria-label="<?php esc_attr_e( 'Close', 'easy-email-builder-lite' ); ?>">&times;</button></div>
	<div class="modal-body">
		<p class="hint"><?php esc_html_e( 'Your previous saved version. If you restore it, the current version is kept here instead.', 'easy-email-builder-lite' ); ?></p>
		<div id="versionList"></div>
	</div>
	</div>
</div>


<div class="eb-drawer-backdrop" id="blockListBackdrop"></div>
<div class="eb-drawer" id="blockListDrawer">
	<div class="eb-drawer-head">
	<h3><?php esc_html_e( 'Block list', 'easy-email-builder-lite' ); ?></h3>
	<button data-close aria-label="<?php esc_attr_e( 'Close', 'easy-email-builder-lite' ); ?>">&times;</button>
	</div>
	<div class="eb-drawer-body">
	<p class="hint"><?php esc_html_e( 'Every block in this email, in order. Click one to jump to it, drag the grip to reorder it among its siblings, or remove it directly.', 'easy-email-builder-lite' ); ?></p>
	<div id="blockListContent"></div>
	</div>
</div>

<div class="modal-overlay" id="exportOverlay">
	<div class="modal">
	<div class="modal-head"><h3><?php esc_html_e( 'Exported Email HTML', 'easy-email-builder-lite' ); ?></h3><button data-close aria-label="<?php esc_attr_e( 'Close', 'easy-email-builder-lite' ); ?>">&times;</button></div>
	<div class="modal-body">
		<p class="hint"><?php esc_html_e( 'Table-based, inline-styled markup. Merge tags and conditional comments are left as they are here. They are filled in with real data when the email is sent. Use Preview to see them filled in.', 'easy-email-builder-lite' ); ?></p>
		<textarea id="exportArea" spellcheck="false" readonly></textarea>
	</div>
	<div class="modal-foot"><button class="btn" id="copyHtmlBtn"><?php esc_html_e( 'Copy HTML', 'easy-email-builder-lite' ); ?></button><button class="btn primary" id="downloadHtmlBtn"><?php esc_html_e( 'Download .html', 'easy-email-builder-lite' ); ?></button></div>
	</div>
</div>

<div class="modal-overlay" id="previewOverlay">
	<div class="modal wide">
	<div class="modal-head"><h3><?php esc_html_e( 'Live Preview', 'easy-email-builder-lite' ); ?></h3><button data-close aria-label="<?php esc_attr_e( 'Close', 'easy-email-builder-lite' ); ?>">&times;</button></div>
	<div class="preview-toolbar">
		<label for="previewSource"><?php esc_html_e( 'Fill dynamic tags with', 'easy-email-builder-lite' ); ?></label>
		<select id="previewSource">
		<option value="sample"><?php esc_html_e( 'Sample data', 'easy-email-builder-lite' ); ?></option>
		<option value="order" id="previewOrderOption"><?php esc_html_e( 'A real WooCommerce order…', 'easy-email-builder-lite' ); ?></option>
		</select>
		<input type="number" id="previewOrderId" min="1" placeholder="<?php esc_attr_e( 'Order ID', 'easy-email-builder-lite' ); ?>" hidden>
		<div class="seg" id="previewDevice" role="group" aria-label="<?php esc_attr_e( 'Preview size', 'easy-email-builder-lite' ); ?>">
			<button type="button" data-device="desktop" class="active"><?php esc_html_e( 'Desktop', 'easy-email-builder-lite' ); ?></button>
			<button type="button" data-device="mobile"><?php esc_html_e( 'Mobile', 'easy-email-builder-lite' ); ?></button>
		</div>
		<button class="btn" id="previewRefreshBtn"><?php esc_html_e( 'Refresh', 'easy-email-builder-lite' ); ?></button>
		<span class="preview-status" id="previewStatus"></span>
	</div>
	<div class="modal-body" style="padding:16px;background:#F0F2F5;">
		<iframe id="previewFrame" title="<?php esc_attr_e( 'Email preview', 'easy-email-builder-lite' ); ?>" sandbox="" style="width:100%;height:60vh;border:1px solid #E2E5EA;background:#fff;border-radius:6px;display:block;margin:0 auto;"></iframe>
	</div>
	</div>
</div>

<div class="modal-overlay" id="galleryOverlay">
	<div class="modal xwide">
	<div class="modal-head"><h3><?php esc_html_e( 'Start from a template', 'easy-email-builder-lite' ); ?></h3><button data-close aria-label="<?php esc_attr_e( 'Close', 'easy-email-builder-lite' ); ?>">&times;</button></div>
	<div class="modal-body">
		<p class="hint"><?php esc_html_e( 'Pick a design to start from. Everything in it is editable — text, colours, images and dynamic WooCommerce content.', 'easy-email-builder-lite' ); ?></p>
		<div class="gallery-filters" id="galleryFilters"></div>
		<div class="gallery-grid" id="galleryGrid"></div>
	</div>
	</div>
</div>

<div class="modal-overlay" id="importOverlay">
	<div class="modal wide">
	<div class="modal-head"><h3><?php esc_html_e( 'Import HTML email', 'easy-email-builder-lite' ); ?></h3><button data-close aria-label="<?php esc_attr_e( 'Close', 'easy-email-builder-lite' ); ?>">&times;</button></div>
	<div class="modal-body">
		<p class="hint"><?php esc_html_e( 'Paste a complete HTML email or upload an .html file. The code is checked first: if anything is broken or unsafe the import is rejected, otherwise it is imported exactly as provided and you can swap its images from the Media Library.', 'easy-email-builder-lite' ); ?></p>
		<div class="import-actions">
		<label class="btn" for="importFile"><?php esc_html_e( 'Upload .html file', 'easy-email-builder-lite' ); ?></label>
		<input type="file" id="importFile" accept=".html,.htm,.txt,text/html" hidden>
		<span class="import-filename" id="importFileName"></span>
		</div>
		<textarea id="importCode" spellcheck="false" placeholder="&lt;!DOCTYPE html&gt;&#10;&lt;html&gt;&#10;  &lt;head&gt;…&lt;/head&gt;&#10;  &lt;body&gt;…&lt;/body&gt;&#10;&lt;/html&gt;"></textarea>
		<div class="import-report" id="importReport" aria-live="polite"></div>
	</div>
	<div class="modal-foot">
		<button class="btn" id="importValidateBtn"><?php esc_html_e( 'Check code', 'easy-email-builder-lite' ); ?></button>
		<button class="btn primary" id="importRunBtn"><?php esc_html_e( 'Import', 'easy-email-builder-lite' ); ?></button>
	</div>
	</div>
</div>

<div class="modal-overlay" id="codeOverlay">
	<div class="modal wide">
	<div class="modal-head"><h3><?php esc_html_e( 'Edit HTML source', 'easy-email-builder-lite' ); ?></h3><button data-close aria-label="<?php esc_attr_e( 'Close', 'easy-email-builder-lite' ); ?>">&times;</button></div>
	<div class="modal-body">
		<textarea id="codeArea" spellcheck="false"></textarea>
		<div class="import-report" id="codeReport" aria-live="polite"></div>
	</div>
	<div class="modal-foot">
		<button class="btn" data-close><?php esc_html_e( 'Cancel', 'easy-email-builder-lite' ); ?></button>
		<button class="btn primary" id="codeApplyBtn"><?php esc_html_e( 'Check & apply', 'easy-email-builder-lite' ); ?></button>
	</div>
	</div>
</div>

<div class="toast" id="toast"></div>

</div>
