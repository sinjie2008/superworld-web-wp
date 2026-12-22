<?php defined('ABSPATH') || exit; ?>
<section class="sw-api-island" id="<?= esc_attr($data['instance']) ?>" data-sw-component data-config="<?= esc_attr(wp_json_encode($data['config'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">
<section class="sw-spec container" data-section-id-preserve="">
    <div class="app-shell">
      <div class="content-column">
        <?php if (!empty($data['config']['title'])): ?><header class="page-header"><div><h1><?= esc_html($data['config']['title']) ?></h1></div></header><?php endif; ?>
        

        <div id="<?= esc_attr($data['instance']) ?>-status-message" role="status" aria-live="polite" aria-busy="false" data-spec-id="status-message"></div>

        <section class="section-block" aria-labelledby="<?= esc_attr($data['instance']) ?>-root-title">
          <div class="section-heading">
            <div>
              <div class="eyebrow">Root Selection</div>
              <h2 class="section-title" id="<?= esc_attr($data['instance']) ?>-root-title" data-spec-id="root-title">Choose starting category</h2>
            </div>
            <span class="badge badge-primary" id="<?= esc_attr($data['instance']) ?>-root-count" data-spec-id="root-count">0 roots</span>
          </div>
          <div class="root-options" id="<?= esc_attr($data['instance']) ?>-root-category-options" data-spec-id="root-category-options"></div>
        </section>

        <section class="section-block" aria-labelledby="<?= esc_attr($data['instance']) ?>-categories-title">
          <div class="section-heading">
            <div>
              <div class="eyebrow">Product Categories</div>
              <h2 class="section-title" id="<?= esc_attr($data['instance']) ?>-categories-title" data-spec-id="categories-title">Pick one or more</h2>
            </div>
            <span class="badge badge-secondary" id="<?= esc_attr($data['instance']) ?>-category-count" data-spec-id="category-count">0 selected</span>
          </div>
          <div class="category-groups" id="<?= esc_attr($data['instance']) ?>-product-categories" data-spec-id="product-categories"></div>
        </section>

        <section class="section-block" aria-labelledby="<?= esc_attr($data['instance']) ?>-filters-title">
          <div class="section-heading">
            <div>
              <div class="eyebrow">Filters</div>
              <h2 class="section-title" id="<?= esc_attr($data['instance']) ?>-filters-title" data-spec-id="filters-title">Series &amp; custom fields</h2>
            </div>
            <button class="btn btn-sm btn-outline-secondary" id="<?= esc_attr($data['instance']) ?>-clear-filters" type="button" data-spec-id="clear-filters">
              <?= esc_html($data['config']['buttonLabels']['clear'] ?? 'Clear') . "\n" ?>
            </button>
          </div>
          <div class="selected-filters" id="<?= esc_attr($data['instance']) ?>-selected-filters" data-spec-id="selected-filters"></div>
          <div class="facet-grid" id="<?= esc_attr($data['instance']) ?>-facet-container" data-spec-id="facet-container"></div>
        </section>

        <section class="section-block results-section" aria-labelledby="<?= esc_attr($data['instance']) ?>-results-title">
          <div class="section-heading results-heading">
            <h2 class="section-title" id="<?= esc_attr($data['instance']) ?>-results-title" data-spec-id="results-title">Products</h2>
            <span class="badge badge-secondary" id="<?= esc_attr($data['instance']) ?>-result-count" data-spec-id="result-count">0 items</span>
          </div>

          <div class="results-toolbar" aria-label="Product result controls">
            <label class="results-search-field" for="<?= esc_attr($data['instance']) ?>-table-search">
              <span>Search Terms:</span>
              <span class="results-search-control">
                <input class="form-control" id="<?= esc_attr($data['instance']) ?>-table-search" type="search" autocomplete="off" aria-label="Search terms" data-spec-id="table-search">
                <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <circle cx="10.5" cy="10.5" r="6.5"></circle>
                  <path d="m15.1 15.1 5.4 5.4"></path>
                </svg>
              </span>
            </label>
            <label class="results-page-size">
              <span>Show</span>
              <select class="form-select" id="<?= esc_attr($data['instance']) ?>-page-size" aria-label="Entries per page" data-spec-id="page-size">
                <option value="10" selected="">10</option>
                <option value="25">25</option>
                <option value="50">50</option>
                <option value="100">100</option>
              </select>
              <span>entries</span>
            </label>
            <button class="btn results-search-button" id="<?= esc_attr($data['instance']) ?>-table-search-submit" type="button" data-spec-id="table-search-submit">
              <?= esc_html($data['config']['buttonLabels']['search'] ?? 'Search') . "\n" ?>
            </button>
            <button class="btn results-inquiry-button" id="<?= esc_attr($data['instance']) ?>-inquiry-button" type="button" disabled="" data-spec-id="inquiry-button">
              <?= esc_html($data['config']['buttonLabels']['inquiry'] ?? 'Inquiry') . "\n" ?>
            </button>
          </div>

          <p class="results-instructions">Choose the products you need, then submit your inquiry or download the specifications.</p>

          <div class="table-responsive">
            <table id="<?= esc_attr($data['instance']) ?>-results-table" role="table" aria-label="Product search results" data-spec-id="results-table">
              <thead role="rowgroup"></thead>
              <tbody role="rowgroup"></tbody>
            </table>
          </div>

          <div class="table-footer">
            <div id="<?= esc_attr($data['instance']) ?>-table-info" role="status" aria-live="polite" data-spec-id="table-info">Showing 0 to 0 of 0 entries</div>
            <nav class="pagination" id="<?= esc_attr($data['instance']) ?>-pagination" aria-label="Product result pages" data-spec-id="pagination"></nav>
          </div>
        </section>
      </div>
    </div>
  </section>
<noscript><p>Enable JavaScript to search the live product catalog.</p></noscript>
</section>
