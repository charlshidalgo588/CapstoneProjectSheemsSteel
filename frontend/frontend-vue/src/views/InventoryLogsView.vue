<template>
  <Layout title="Inventory Logs">
    <div id="inventory-print-area" class="inv-logs" ref="rootEl">

      <!-- ══════════════ PRINT-ONLY LETTERHEAD ══════════════ -->
      <div class="print-only print-header">
        <div class="ph-band"></div>
        <div class="ph-row">
          <div class="ph-brand">
            <span class="ph-logo">SS</span>
            <div>
              <p class="ph-name">Sheem Steel Construction Company</p>
              <p class="ph-tag">Inventory Management</p>
            </div>
          </div>
          <dl class="ph-meta">
            <div><dt>Report no.</dt><dd>{{ reportRef }}</dd></div>
            <div><dt>Period</dt><dd>{{ filterLabel }}</dd></div>
            <div><dt>Generated</dt><dd>{{ printGeneratedAt }}</dd></div>
            <div><dt>Records</dt><dd>{{ formatNumber(inventoryLogs.length) }} movements</dd></div>
          </dl>
        </div>
        <div class="ph-title-row">
          <div>
            <p class="ph-kicker">Stock movement report</p>
            <h1 class="ph-title">Inventory Logs</h1>
          </div>
          <div class="ph-title-right">
            <p class="ph-period">{{ filterLabel }}</p>
            <span class="ph-chip" :class="isCurrentPeriod ? 'ph-chip--live' : 'ph-chip--closed'">{{ isCurrentPeriod ? 'In progress' : 'Closed period' }}</span>
          </div>
        </div>
        <p class="ph-lead">{{ execSummary }}</p>
      </div>

      <!-- ══════════════ SCREEN HEADER ══════════════
           .page-top uses display: contents so its children sit directly inside .inv-logs.
           On phones the export buttons live here so the pinned bar stays slim. -->
      <div class="page-top">
        <header class="page-header">
          <div class="page-heading">
            <h1 class="page-title">Inventory Logs</h1>
            <p v-if="lastUpdated && !isFiltering" class="page-updated">Updated {{ lastUpdated }}</p>
          </div>

          <!-- Phone-only export row (the desktop one lives in the period bar) -->
          <div class="report-toolbar report-toolbar--header" role="group" aria-label="Export this report">
            <button type="button" class="rt-btn" @click="copyReport" :disabled="copyState === 'copying' || isFiltering">
              <i class="fa-solid" :class="copyState === 'copied' ? 'fa-check' : copyState === 'error' ? 'fa-triangle-exclamation' : 'fa-copy'"></i>
              {{ copyState === 'copied' ? 'Copied' : copyState === 'error' ? 'Copy failed' : 'Copy' }}
            </button>
            <button type="button" class="rt-btn" @click="exportCSV" :disabled="isFiltering">
              <i class="fa-solid" :class="csvState === 'done' ? 'fa-check' : 'fa-file-csv'"></i>
              {{ csvState === 'done' ? 'Saved' : 'CSV' }}
            </button>
            <button type="button" class="rt-btn rt-btn--primary" @click="printReport" :disabled="isFiltering || printing">
              <i class="fa-solid" :class="printing ? 'fa-spinner fa-spin' : 'fa-print'"></i>
              {{ printing ? 'Preparing…' : 'Print' }}
            </button>
          </div>
        </header>
      </div>

      <!-- ══════════════ TOP BLOCK ══════════════
           On screen only the period bar is pinned; the summary cards scroll away.
           On paper this block holds the summary tiles. -->
      <div class="top-block" ref="topBlock" :style="{ '--stack-top': stickyTop + 'px' }">

        <h2 class="section-title print-only print-sec-title">Inventory Activity Summary</h2>

        <!-- PERIOD BAR -->
        <div class="period-bar" ref="periodBar" role="group" aria-label="Report period">
          <div class="seg" role="group" aria-label="Group logs by">
            <button
              v-for="m in MODES"
              :key="m.key"
              type="button"
              class="seg-btn"
              :class="{ 'seg-btn--active': activeUnit === m.key }"
              :aria-pressed="activeUnit === m.key"
              @click="setUnit(m.key)"
            >{{ m.label }}</button>
          </div>

          <div class="period-nav">
            <button
              type="button"
              class="icon-btn"
              :disabled="!canGoPrev || isFiltering"
              :aria-label="`Previous ${periodNoun}`"
              :title="periodMode === 'range' ? `Go back ${rangeStepText}` : null"
              @click="shiftPeriod(-1)"
            >
              <i class="fa-solid fa-chevron-left"></i>
            </button>

            <!-- Calendar picker -->
            <div class="picker" ref="pickerRoot">
              <button
                ref="pickerTrigger"
                type="button"
                class="picker-trigger"
                :class="{ 'picker-trigger--open': pickerOpen }"
                aria-haspopup="dialog"
                :aria-expanded="pickerOpen"
                :aria-label="`Choose ${periodNoun}. Selected: ${pickerLabel}`"
                @click="togglePicker"
              >
                <i class="fa-solid fa-calendar-days picker-ico"></i>
                <span>{{ pickerLabel }}</span>
                <i class="fa-solid fa-chevron-down picker-caret"></i>
              </button>

              <!-- Phones: dim the page behind the bottom-sheet picker -->
              <div v-if="pickerOpen" class="picker-backdrop" aria-hidden="true" @click="closePicker(true)"></div>

              <Transition name="pop">
                <div v-if="pickerOpen" class="picker-pop" role="dialog" :aria-label="`Choose ${periodNoun}`">
                  <span class="pk-grab" aria-hidden="true"></span>

                  <!-- One / Range switch -->
                  <div class="seg seg--sm pk-span" role="group" :aria-label="`Show one ${activeUnit} or a range`">
                    <button
                      type="button"
                      class="seg-btn"
                      :class="{ 'seg-btn--active': periodMode !== 'range' }"
                      :aria-pressed="periodMode !== 'range'"
                      @click="setSpan('single', true)"
                    >{{ singleBtnLabel }}</button>
                    <button
                      type="button"
                      class="seg-btn"
                      :class="{ 'seg-btn--active': periodMode === 'range' }"
                      :aria-pressed="periodMode === 'range'"
                      @click="setSpan('range', true)"
                    >{{ rangeBtnLabel }}</button>
                  </div>

                  <!-- Range mode: From → To -->
                  <template v-if="showRangeHead">
                    <div class="pk-range">
                      <div class="pk-range-box" :class="{ 'pk-range-box--active': !pkDraftStart }">
                        <span>From</span>
                        <strong>{{ pkRangeFrom }}</strong>
                      </div>
                      <div class="pk-range-box" :class="{ 'pk-range-box--active': !!pkDraftStart }">
                        <span>To</span>
                        <strong>{{ pkRangeTo }}</strong>
                      </div>
                    </div>
                    <p class="pk-hint">{{ pkHintText }}</p>
                  </template>

                  <div class="pk-head">
                    <button type="button" class="pk-nav" :class="{ 'pk-nav--hide': pickerView === 'years' }" :disabled="!pkCanPrev" aria-label="Previous" @click="pkShift(-1)">
                      <i class="fa-solid fa-chevron-left"></i>
                    </button>
                    <button type="button" class="pk-title" :disabled="pickerView === 'years'" @click="pkUp">
                      {{ pkTitle }}
                      <i v-if="pickerView !== 'years'" class="fa-solid fa-chevron-down"></i>
                    </button>
                    <button type="button" class="pk-nav" :class="{ 'pk-nav--hide': pickerView === 'years' }" :disabled="!pkCanNext" aria-label="Next" @click="pkShift(1)">
                      <i class="fa-solid fa-chevron-right"></i>
                    </button>
                  </div>

                  <!-- Days -->
                  <div v-if="pickerView === 'days'" class="pk-days" @mouseleave="pkHover(null)">
                    <span v-for="w in PK_WEEKDAYS" :key="w" class="pk-dow">{{ w }}</span>
                    <template v-for="(c, i) in pkDayCells" :key="i">
                      <span v-if="!c" class="pk-blank"></span>
                      <button
                        v-else
                        type="button"
                        class="pk-day"
                        :class="{
                          'pk-on': c.selected,
                          'pk-today': c.today,
                          'pk-mid': c.inRange,
                          'pk-edge-s': c.edge === 'start',
                          'pk-edge-e': c.edge === 'end',
                        }"
                        :disabled="c.future || c.tooFar"
                        :aria-pressed="c.selected"
                        :aria-label="c.title"
                        @mouseenter="pkHover(c.key)"
                        @focus="pkHover(c.key)"
                        @click="pkPickDay(c.key)"
                      >{{ c.d }}</button>
                    </template>
                  </div>

                  <!-- Months -->
                  <div v-else-if="pickerView === 'months'" class="pk-grid" @mouseleave="pkHoverMonth(null)">
                    <button
                      v-for="c in pkMonthCells"
                      :key="c.key"
                      type="button"
                      class="pk-cell"
                      :class="{
                        'pk-on': c.selected,
                        'pk-today': c.today,
                        'pk-mid': c.inRange,
                        'pk-edge-s': c.edge === 'start',
                        'pk-edge-e': c.edge === 'end',
                      }"
                      :disabled="c.future || c.tooFar"
                      :aria-pressed="c.selected"
                      :aria-label="c.title"
                      @mouseenter="pkHoverMonth(c.key)"
                      @focus="pkHoverMonth(c.key)"
                      @click="pkPickMonth(c.m)"
                    >{{ c.label }}</button>
                  </div>

                  <!-- Years -->
                  <div v-else class="pk-grid" @mouseleave="pkHoverYear(null)">
                    <button
                      v-for="c in pkYearCells"
                      :key="c.y"
                      type="button"
                      class="pk-cell"
                      :class="{
                        'pk-on': c.selected,
                        'pk-today': c.today,
                        'pk-mid': c.inRange,
                        'pk-edge-s': c.edge === 'start',
                        'pk-edge-e': c.edge === 'end',
                      }"
                      :disabled="c.tooFar"
                      :aria-pressed="c.selected"
                      @mouseenter="pkHoverYear(c.y)"
                      @focus="pkHoverYear(c.y)"
                      @click="pkPickYear(c.y)"
                    >{{ c.y }}</button>
                  </div>

                  <div class="pk-foot">
                    <button type="button" class="pk-link pk-link--muted" @click="closePicker(true)">Close</button>
                    <span v-if="periodMode === 'range'" class="pk-limit">{{ rangeLimitText }}</span>
                    <button v-else type="button" class="pk-link" :disabled="isCurrentPeriod" @click="pkGoCurrent">
                      <i class="fa-solid fa-location-crosshairs"></i>{{ currentLabel }}
                    </button>
                  </div>
                </div>
              </Transition>
            </div>

            <button
              type="button"
              class="icon-btn"
              :disabled="!canGoNext || isFiltering"
              :aria-label="`Next ${periodNoun}`"
              :title="periodMode === 'range' ? `Go forward ${rangeStepText}` : null"
              @click="shiftPeriod(1)"
            >
              <i class="fa-solid fa-chevron-right"></i>
            </button>
          </div>

          <button v-if="periodMode !== 'range' && !isCurrentPeriod" type="button" class="link-btn link-btn--current" :disabled="isFiltering" @click="goCurrent">
            <i class="fa-solid fa-rotate-left"></i>{{ currentLabel }}
          </button>

          <!-- Right side: status + Copy / CSV / Print (hidden on phones; see header) -->
          <div class="period-end">
            <div class="period-status" aria-live="polite">
              <span v-if="isFiltering" class="period-status-text period-status-text--busy">
                <i class="fa-solid fa-spinner fa-spin"></i> Updating…
              </span>
              <span v-else-if="lastUpdated" class="period-status-text">Updated {{ lastUpdated }}</span>
            </div>

            <div class="report-toolbar" role="group" aria-label="Export this report">
              <button type="button" class="rt-btn" @click="copyReport" :disabled="copyState === 'copying' || isFiltering">
                <i class="fa-solid" :class="copyState === 'copied' ? 'fa-check' : copyState === 'error' ? 'fa-triangle-exclamation' : 'fa-copy'"></i>
                {{ copyState === 'copied' ? 'Copied' : copyState === 'error' ? 'Copy failed' : 'Copy' }}
              </button>
              <button type="button" class="rt-btn" @click="exportCSV" :disabled="isFiltering">
                <i class="fa-solid" :class="csvState === 'done' ? 'fa-check' : 'fa-file-csv'"></i>
                {{ csvState === 'done' ? 'Saved' : 'CSV' }}
              </button>
              <button type="button" class="rt-btn rt-btn--primary" @click="printReport" :disabled="isFiltering || printing">
                <i class="fa-solid" :class="printing ? 'fa-spinner fa-spin' : 'fa-print'"></i>
                {{ printing ? 'Preparing…' : 'Print' }}
              </button>
            </div>
          </div>
        </div>

        <!-- SUMMARY CARDS: each one opens the data behind it -->
        <div class="kpi-strip" :class="{ 'is-busy': isFiltering }">
          <button
            v-for="c in kpiCards"
            :key="c.key"
            type="button"
            class="kpi-card"
            :class="{ 'kpi-card--featured': c.featured, 'kpi-card--alert': c.alert }"
            :title="c.hint"
            :aria-label="`${c.label}: ${c.value}. ${c.hint}`"
            @click="onKpiClick(c)"
          >
            <span class="kpi-head">
              <span class="kpi-icon-wrap" :class="'kpi-icon-wrap--' + c.color"><i class="fa-solid" :class="c.icon"></i></span>
              <span class="kpi-label">{{ c.label }}</span>
            </span>
            <span class="kpi-value" :class="[c.tone ? 'kpi-value--' + c.tone : '', c.zero ? 'kpi-value--zero' : '']">{{ c.value }}</span>
            <span class="kpi-hint">{{ c.action }}<i class="fa-solid fa-chevron-right"></i></span>
            <span class="kpi-accent-bar" :class="'kpi-accent-bar--' + c.color"></span>
          </button>
        </div>
      </div>

      <!-- SECTION JUMP BAR -->
      <nav class="section-nav" aria-label="Jump to a section">
        <button
          v-for="n in sectionNav"
          :key="n.id"
          type="button"
          class="nav-chip"
          :class="{ 'nav-chip--active': activeSection === n.id }"
          :aria-current="activeSection === n.id ? 'true' : null"
          @click="n.modal ? openHistory() : jumpTo(n.id)"
        >
          <i class="fa-solid" :class="n.icon"></i>{{ n.label }}<span class="nav-count">{{ n.count }}</span>
        </button>
      </nav>

      <!-- ERROR NOTICE -->
      <div v-if="loadError" class="notice" role="alert">
        <i class="fa-solid fa-triangle-exclamation"></i>
        <span>{{ loadError }}</span>
        <button type="button" class="link-btn" @click="refresh">Try again</button>
      </div>

      <!-- ══════════ BENTO GRID ══════════
           Wide screens:
             row 1  Top adjusted (8)    | Period snapshot (4)
             row 2  Latest (4)          | Extra services (8)
           Smaller screens: one column. -->
      <div class="bento" :class="{ 'is-busy': isFiltering }" :aria-busy="isFiltering">

        <!-- ══════════ LATEST ACTIVITY ══════════ -->
        <div id="sec-latest" class="section section--screen sec-anchor">
          <div class="card" :class="{ 'card--flash': flashId === 'sec-latest' }">
            <div class="card-header">
              <div class="card-head-main">
                <span class="card-ico card-ico--blue"><i class="fa-solid fa-clock-rotate-left"></i></span>
                <div>
                  <h2 class="card-title">Latest activity</h2>
                  <p class="card-sub">The most recent stock movements. Select one to see it in the history.</p>
                </div>
              </div>
              <div class="card-head-end">
                <button type="button" class="link-btn" @click="openHistory()"><i class="fa-solid fa-expand"></i>View all</button>
              </div>
            </div>

            <div class="card-body">
              <ul v-if="feedGroups.length" class="feed">
                <template v-for="g in feedGroups" :key="g.label">
                <li class="feed-day">{{ g.label }}</li>
                <li
                  v-for="item in g.items"
                  :key="item.id"
                  class="feed-item"
                  :class="'feed-item--' + item.qty_info.tone"
                  role="button"
                  tabindex="0"
                  :title="'See ' + item.ProductName + ' in history'"
                  @click="openHistory('all', item.ProductName)"
                  @keydown.enter="openHistory('all', item.ProductName)"
                >
                  <div class="feed-main">
                    <p class="feed-name">{{ item.ProductName }}</p>
                    <p class="feed-meta">
                      <span class="feed-type">{{ item.type_pill.label }}</span>
                      <template v-if="item.VariantLabel"> · {{ item.VariantLabel }}</template>
                      · {{ dateOnly(item.created_at) }}, {{ timeOnly(item.created_at) }}
                    </p>
                  </div>
                  <div class="feed-qty">
                    <span class="qty-main" :class="'qty-main--' + item.qty_info.tone">{{ item.qty_info.main }}</span>
                    <span v-if="item.qty_info.caption" class="feed-cap">{{ item.qty_info.caption }}</span>
                  </div>
                </li>
                </template>
              </ul>
              <div v-else class="empty-state">
                <i class="fa-solid fa-inbox"></i>
                <p>No activity in this period.</p>
                <span>Try another date or a wider range.</span>
              </div>
            </div>
          </div>
        </div>

        <!-- ══════════ PRINT-ONLY: FULL INVENTORY LOGS ══════════ -->
        <div id="sec-logs" class="section print-only print-logs">
          <div class="card">
            <div class="card-header">
              <div class="card-head-main">
                <div>
                  <h2 class="card-title">Inventory Logs</h2>
                  <p class="card-sub">Every stock movement in this period, including cut sales and leftover updates.</p>
                </div>
              </div>
            </div>
            <div v-if="printAll" class="table-wrap">
              <table class="data-table data-table--fixed">
                <thead>
                  <tr>
                    <th style="width:30%">Product</th>
                    <th style="width:16%">Type</th>
                    <th style="width:24%">Quantity</th>
                    <th style="width:12%">Date</th>
                    <th style="width:18%">Notes</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in inventoryLogs" :key="item.id" :class="'row--' + item.qty_info.tone">
                    <td>
                      <div class="cell-product">{{ item.ProductName }}</div>
                      <div class="cell-meta">
                        <span class="cell-sku">{{ item.SKU }}</span>
                        <span v-if="item.Unit" class="unit-pill">{{ unitLabel(item.Unit) }}</span>
                        <span v-if="item.VariantLabel" class="size-pill">Size {{ item.VariantLabel }}</span>
                        <span v-if="item.CategoryName" class="category-pill">{{ item.CategoryName }}</span>
                      </div>
                    </td>
                    <td>
                      <div class="pill-stack">
                        <span class="status-pill" :class="'status-pill--' + item.type_pill.tone">{{ item.type_pill.label }}</span>
                        <div class="pill-sub">
                          <span v-if="isLeftoverUsed(item)" class="status-pill status-pill--rem">Leftover used</span>
                          <span v-if="isNewProduct(item)" class="status-pill status-pill--new">New</span>
                          <span v-if="item.is_cut" class="status-pill status-pill--cut">Cut</span>
                        </div>
                      </div>
                    </td>
                    <td class="cell-qty">
                      <div class="qty-main" :class="'qty-main--' + item.qty_info.tone">{{ item.qty_info.main }}</div>
                      <div v-if="item.qty_info.caption" class="qty-caption">{{ item.qty_info.caption }}</div>
                      <div v-if="item.qty_info.details.length" class="qty-chips">
                        <span v-for="d in item.qty_info.details" :key="d.label" class="qty-chip"><em>{{ d.label }}</em>{{ d.value }}</span>
                      </div>
                    </td>
                    <td class="cell-date">
                      <div class="cell-date-day">{{ dateOnly(item.created_at) }}</div>
                      <div class="cell-date-time">{{ timeOnly(item.created_at) }}</div>
                    </td>
                    <td class="cell-muted cell-notes">{{ item.notes }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- ══════════ TOP ADJUSTED PRODUCTS ══════════ -->
        <div id="sec-top" class="section sec-anchor">
          <div class="card" :class="{ 'card--flash': flashId === 'sec-top' }">
            <div class="card-header">
              <div class="card-head-main">
                <span class="card-ico card-ico--orange"><i class="fa-solid fa-ranking-star"></i></span>
                <div>
                  <h2 class="card-title">Top adjusted products</h2>
                  <p class="card-sub">Products with the most stock movements. Net is stock in minus stock out. Select a product to see its movements.</p>
                </div>
              </div>
              <div class="card-head-end">
                <span class="card-count">{{ topAdjustedProducts.length }} {{ topAdjustedProducts.length === 1 ? 'product' : 'products' }}</span>
              </div>
            </div>

            <div class="card-body">
              <div v-if="topAdjustedProducts.length" class="table-wrap">
                <table id="topAdjustedTable" class="data-table data-table--fixed data-table--stack">
                  <thead>
                    <tr>
                      <th style="width:34%">Product</th>
                      <th style="width:14%">Adjustments</th>
                      <th style="width:17%">Stock in</th>
                      <th style="width:17%">Stock out</th>
                      <th style="width:18%">Net</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="item in topAdjustedProducts"
                      :key="item.ProductID ?? item.id"
                      class="row-link"
                      tabindex="0"
                      :title="'See ' + item.ProductName + ' movements'"
                      @click="openHistory('all', item.ProductName)"
                      @keydown.enter="openHistory('all', item.ProductName)"
                    >
                      <td data-label="Product">
                        <div class="cell-prod">
                          <span class="avatar" aria-hidden="true">{{ initials(item.ProductName) }}</span>
                          <div class="cell-prod-text">
                            <div class="cell-product">{{ item.ProductName }}</div>
                            <div class="cell-meta">
                              <span class="cell-sku">{{ item.SKU }}</span>
                              <span v-if="item.Unit" class="unit-pill">{{ unitLabel(item.Unit) }}</span>
                            </div>
                          </div>
                        </div>
                      </td>
                      <td data-label="Adjustments" class="cell-muted"><strong class="cell-strong">{{ item.adjustment_count }}</strong></td>
                      <td data-label="Stock in" class="cell-positive" :data-order="num(item.total_stock_in)">+{{ formatQty(item.total_stock_in, item.Unit) }}</td>
                      <td data-label="Stock out" class="cell-negative" :data-order="num(item.total_stock_out)">-{{ formatQty(item.total_stock_out, item.Unit) }}</td>
                      <td data-label="Net" :class="netInfo(item).cls" :data-order="netInfo(item).n">{{ netInfo(item).text }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <div v-else class="empty-state">
                <i class="fa-solid fa-boxes-stacked"></i>
                <p>No adjusted products in this period.</p>
                <span>Stock movements will be ranked here.</span>
              </div>
            </div>
          </div>
        </div>

        <!-- ══════════ PERIOD SNAPSHOT (screen only) ══════════ -->
        <div id="sec-snapshot" class="section section--screen">
          <div class="card card--snap">
            <div class="card-header">
              <div class="card-head-main">
                <span class="card-ico card-ico--green"><i class="fa-solid fa-chart-pie"></i></span>
                <div>
                  <h2 class="card-title">Period snapshot</h2>
                  <p class="card-sub">Stock in versus stock out.</p>
                </div>
              </div>
            </div>

            <div class="snap-net">
              <span class="snap-net-label">Net movement</span>
              <strong class="snap-net-value" :class="snapshot.net > 0 ? 'is-in' : snapshot.net < 0 ? 'is-out' : ''">
                {{ snapshot.net > 0 ? '+' : snapshot.net < 0 ? '-' : '' }}{{ formatNumber(Math.abs(snapshot.net)) }}
              </strong>
            </div>

            <div class="snap-bar" :class="{ 'snap-bar--empty': !snapshot.hasData }" aria-hidden="true">
              <span class="snap-bar-in" :style="{ width: snapshot.inPct + '%' }"></span>
              <span class="snap-bar-out" :style="{ width: snapshot.outPct + '%' }"></span>
            </div>
            <div class="snap-legend">
              <span class="snap-key snap-key--in"><i></i>Stock in <b>+{{ formatNumber(snapshot.inn) }}</b></span>
              <span class="snap-key snap-key--out"><i></i>Stock out <b>-{{ formatNumber(snapshot.out) }}</b></span>
            </div>

            <ul class="snap-list">
              <li><span>Adjustments</span><strong>{{ formatNumber(snapshot.total) }}</strong></li>
              <li><span>Manual</span><strong>{{ formatNumber(snapshot.manual) }}</strong></li>
              <li><span>Cut pieces sold</span><strong>{{ formatNumber(snapshot.cut) }}</strong></li>
              <li v-if="snapshot.topName"><span>Most active</span><strong class="snap-top">{{ snapshot.topName }}</strong></li>
            </ul>
          </div>
        </div>

        <!-- ══════════ EXTRA SERVICES ══════════ -->
        <div id="sec-services" class="section sec-anchor">
          <div class="card" :class="{ 'card--flash': flashId === 'sec-services' }">
            <div class="card-header">
              <div class="card-head-main">
                <span class="card-ico card-ico--green"><i class="fa-solid fa-screwdriver-wrench"></i></span>
                <div>
                  <h2 class="card-title">Extra services</h2>
                  <p class="card-sub">Labour fees charged on sales, split between the worker and the owner.</p>
                </div>
              </div>
              <div class="card-head-end">
                <span class="card-count">{{ services.length }} {{ services.length === 1 ? 'service' : 'services' }}</span>
              </div>
            </div>

            <div class="card-body">
              <div v-if="services.length" class="svc-stats">
                <div class="svc-stat"><span>Total fees</span><strong>{{ peso(serviceTotals.fee) }}</strong></div>
                <div class="svc-stat svc-stat--out"><span>Worker share</span><strong>{{ peso(serviceTotals.worker) }}</strong></div>
                <div class="svc-stat svc-stat--in"><span>Owner share</span><strong>{{ peso(serviceTotals.owner) }}</strong></div>
              </div>

              <div v-if="services.length" class="table-wrap">
                <table class="data-table data-table--plain data-table--fixed data-table--stack svc-table">
                  <thead>
                    <tr>
                      <th style="width:12%">Date</th>
                      <th style="width:11%">Receipt</th>
                      <th style="width:23%">Service</th>
                      <th style="width:13%">Fee</th>
                      <th style="width:13%">Worker</th>
                      <th style="width:14%">Worker share</th>
                      <th style="width:14%">Owner share</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(s, i) in visibleServices" :key="s.SaleID + '-' + i">
                      <td data-label="Date" class="cell-faint">{{ s.SaleDate }}</td>
                      <td data-label="Receipt" class="cell-muted">{{ receiptNo(s.SaleID) }}</td>
                      <td data-label="Service" class="cell-product">{{ s.Description }}</td>
                      <td data-label="Fee" class="cell-muted">{{ peso(s.Fee) }}</td>
                      <td data-label="Worker" class="cell-muted">{{ s.WorkerName }}</td>
                      <td data-label="Worker share" class="cell-negative">{{ peso(s.WorkerAmount) }}<span class="cell-pct">{{ pct(s.WorkerPct) }}</span></td>
                      <td data-label="Owner share" class="cell-positive">{{ peso(s.OwnerAmount) }}<span class="cell-pct">{{ pct(s.OwnerPct) }}</span></td>
                    </tr>
                  </tbody>
                  <tfoot>
                    <tr class="svc-total">
                      <td colspan="3">Total<span v-if="services.length > SVC_PAGE_SIZE"> (all {{ services.length }})</span></td>
                      <td>{{ peso(serviceTotals.fee) }}</td>
                      <td></td>
                      <td>{{ peso(serviceTotals.worker) }}</td>
                      <td>{{ peso(serviceTotals.owner) }}</td>
                    </tr>
                  </tfoot>
                </table>
              </div>
              <div v-else class="empty-state">
                <i class="fa-solid fa-screwdriver-wrench"></i>
                <p>No extra services in this period.</p>
                <span>Labour fees added to sales will show up here.</span>
              </div>

              <div v-if="services.length > SVC_PAGE_SIZE && !printAll" class="svc-pager">
                <span class="svc-pager-info">Showing {{ svcFrom }} to {{ svcTo }} of {{ services.length }}</span>
                <div class="svc-pager-btns">
                  <button type="button" class="svc-pg-btn" :disabled="svcPage <= 1" @click="svcPage--">Previous</button>
                  <span class="svc-pg-now">Page {{ svcPage }} of {{ svcPages }}</span>
                  <button type="button" class="svc-pg-btn" :disabled="svcPage >= svcPages" @click="svcPage++">Next</button>
                </div>
              </div>
            </div>
          </div>
        </div>

      </div><!-- /.bento -->

      <!-- ALL HISTORY MODAL (a bottom sheet on phones) -->
      <div v-if="histModal.open" class="il-modal-backdrop" @click.self="closeHistory">
        <div class="il-modal il-modal--wide" role="dialog" aria-modal="true" aria-label="All inventory history">
          <span class="il-modal-grab" aria-hidden="true"></span>
          <div class="il-modal-head">
            <div>
              <p class="card-eyebrow">{{ filterLabel }}</p>
              <h3 class="il-modal-title">All inventory history</h3>
              <p class="il-modal-sub">{{ formatNumber(historyAll.length) }} of {{ formatNumber(inventoryLogs.length) }} movements</p>
            </div>
            <button type="button" class="il-modal-close" @click="closeHistory" aria-label="Close">
              <i class="fa-solid fa-xmark"></i>
            </button>
          </div>

          <div class="hist-tools">
            <div class="seg seg--sm" role="group" aria-label="Filter history">
              <button
                v-for="f in LOG_FILTERS"
                :key="f.key"
                type="button"
                class="seg-btn"
                :class="{ 'seg-btn--active': histModal.filter === f.key, 'seg-btn--zero': !logCounts[f.key] && histModal.filter !== f.key }"
                :aria-pressed="histModal.filter === f.key"
                @click="setHistoryFilter(f.key)"
              >{{ f.label }}<span class="seg-count">{{ logCounts[f.key] }}</span></button>
            </div>
            <button v-if="histModal.filter === 'stock_in' || histModal.filter === 'stock_out'" type="button" class="link-btn" @click="openBreakdown(histModal.filter)">
              <i class="fa-solid fa-chart-simple"></i>View breakdown
            </button>
            <label class="hist-sort">
              <span>Sort</span>
              <select v-model="histModal.sort" aria-label="Sort history">
                <option value="newest">Newest first</option>
                <option value="oldest">Oldest first</option>
              </select>
            </label>
            <label class="hist-search">
              <i class="fa-solid fa-magnifying-glass"></i>
              <input ref="histSearchEl" type="text" enterkeyhint="search" autocomplete="off" v-model="histModal.q" placeholder="Search product, SKU or notes" @input="onHistorySearch" />
              <button v-if="histModal.q" type="button" class="hist-clear" aria-label="Clear search" @click.prevent="clearHistorySearch"><i class="fa-solid fa-xmark"></i></button>
            </label>
          </div>

          <div class="il-modal-body hist-body">
            <table v-if="historyRows.length" class="data-table data-table--fixed data-table--stack hist-table">
              <thead>
                <tr>
                  <th style="width:30%">Product</th>
                  <th style="width:15%">Type</th>
                  <th style="width:25%">Quantity</th>
                  <th style="width:14%">Date</th>
                  <th style="width:16%">Notes</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in historyRows" :key="item.id" :class="'row--' + item.qty_info.tone">
                  <td data-label="Product">
                    <div class="cell-product">{{ item.ProductName }}</div>
                    <div class="cell-meta">
                      <span class="cell-sku">{{ item.SKU }}</span>
                      <span v-if="item.Unit" class="unit-pill">{{ unitLabel(item.Unit) }}</span>
                      <span v-if="item.VariantLabel" class="size-pill">Size {{ item.VariantLabel }}</span>
                    </div>
                  </td>
                  <td data-label="Type">
                    <div class="pill-stack">
                      <span class="status-pill" :class="'status-pill--' + item.type_pill.tone">{{ item.type_pill.label }}</span>
                      <div class="pill-sub">
                        <span v-if="isLeftoverUsed(item)" class="status-pill status-pill--rem"><i class="fa-solid fa-ruler-horizontal"></i> Leftover used</span>
                        <span v-if="isNewProduct(item)" class="status-pill status-pill--new">New</span>
                        <span v-if="item.is_cut" class="status-pill status-pill--cut"><i class="fa-solid fa-scissors"></i> Cut</span>
                      </div>
                    </div>
                  </td>
                  <td data-label="Quantity" class="cell-qty">
                    <div class="qty-main" :class="'qty-main--' + item.qty_info.tone">{{ item.qty_info.main }}</div>
                    <div v-if="item.qty_info.caption" class="qty-caption">{{ item.qty_info.caption }}</div>
                    <div v-if="item.qty_info.details.length" class="qty-chips">
                      <span v-for="d in item.qty_info.details" :key="d.label" class="qty-chip"><em>{{ d.label }}</em>{{ d.value }}</span>
                    </div>
                  </td>
                  <td data-label="Date" class="cell-date">
                    <div class="cell-date-day">{{ dateOnly(item.created_at) }}</div>
                    <div class="cell-date-time">{{ timeOnly(item.created_at) }}</div>
                  </td>
                  <td data-label="Notes" class="cell-muted cell-notes">{{ item.notes }}</td>
                </tr>
              </tbody>
            </table>
            <div v-else class="empty-state">
              <i class="fa-solid fa-magnifying-glass"></i>
              <p>No movements match.</p>
              <span>Clear the search or pick another filter.</span>
              <button type="button" class="link-btn" @click="resetHistoryFilters">Show all movements</button>
            </div>

            <div v-if="historyAll.length > historyRows.length" class="hist-more">
              <span>Showing {{ formatNumber(historyRows.length) }} of {{ formatNumber(historyAll.length) }}</span>
              <button type="button" class="svc-pg-btn" @click="showMoreHistory">Show {{ Math.min(HISTORY_PAGE, historyAll.length - historyRows.length) }} more</button>
            </div>
          </div>
        </div>
      </div>

      <!-- BREAKDOWN MODAL (product total + one line per size) -->
      <div v-if="breakdown.open" class="il-modal-backdrop il-modal-backdrop--top" @click.self="closeBreakdown">
        <div class="il-modal" role="dialog" aria-modal="true" :aria-label="breakdownTitle">
          <span class="il-modal-grab" aria-hidden="true"></span>
          <div class="il-modal-head">
            <div>
              <p class="card-eyebrow">{{ filterLabel }}</p>
              <h3 class="il-modal-title">{{ breakdownTitle }}</h3>
            </div>
            <button type="button" class="il-modal-close" @click="closeBreakdown" aria-label="Close">
              <i class="fa-solid fa-xmark"></i>
            </button>
          </div>

          <div class="il-unit-chips" v-if="breakdownByUnit.length">
            <span v-for="u in breakdownByUnit" :key="u.unit" class="il-unit-chip"
              :class="breakdown.type === 'stock_in' ? 'il-unit-chip--in' : 'il-unit-chip--out'">{{ formatQty(u.total, u.unit) }}</span>
          </div>

          <div class="il-modal-body">
            <table class="il-break-table" v-if="breakdownRows.length">
              <thead>
                <tr><th>Product / size</th><th>Movements</th><th>Quantity</th></tr>
              </thead>
              <tbody>
                <template v-for="r in breakdownRows" :key="r.key">
                  <tr :class="{ 'il-prod-row--has-sizes': r.variants.length }">
                    <td>
                      <div class="cell-product">{{ r.name }}</div>
                      <div class="cell-sku">{{ r.sku }}</div>
                    </td>
                    <td class="cell-muted">{{ r.count }}</td>
                    <td :class="breakdown.type === 'stock_in' ? 'cell-positive' : 'cell-negative'">
                      {{ breakdown.type === 'stock_in' ? '+' : '-' }}{{ formatQty(r.total, r.unit) }}
                    </td>
                  </tr>

                  <tr v-for="v in r.variants" :key="r.key + '|' + v.key" class="il-var-row">
                    <td>
                      <div class="il-var-name">
                        <span class="il-var-dot"></span>
                        <span>{{ v.label }}</span>
                        <span v-if="v.price != null" class="il-var-price">{{ peso(v.price) }}</span>
                      </div>
                      <div v-if="v.cutCount" class="il-var-note">
                        <i class="fa-solid fa-scissors"></i> {{ v.cutCount }} cut sale{{ v.cutCount > 1 ? 's' : '' }}
                      </div>
                    </td>
                    <td class="cell-muted">{{ v.count }}</td>
                    <td :class="breakdown.type === 'stock_in' ? 'cell-positive' : 'cell-negative'">
                      {{ breakdown.type === 'stock_in' ? '+' : '-' }}{{ formatQty(v.total, r.unit) }}
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
            <div v-else class="empty-state">
              <i class="fa-solid fa-inbox"></i>
              <p>Nothing recorded for this period.</p>
            </div>
          </div>
        </div>
      </div>

      <!-- ══════════════ PRINT-ONLY NOTES, SIGN-OFF & END ══════════════ -->
      <div class="print-only print-notes">
        <p class="pn-title">Notes &amp; approval</p>
        <ul>
          <li><b>Quantities</b> are recorded per movement. Cut sales also show the length sold, the leftover length and the full piece length.</li>
          <li><b>Leftover used</b> is counted as a stock out of that leftover piece.</li>
          <li><b>Extra services</b> are split between the worker's pass-through share and the owner's share.</li>
          <li><b>Times</b> are shown in local time (Asia/Manila).</li>
          <li v-if="isCurrentPeriod"><b>Partial figures.</b> This period is still in progress, so totals may change.</li>
        </ul>
        <div class="pn-sign">
          <div><span></span><p>Prepared by</p></div>
          <div><span></span><p>Reviewed by</p></div>
          <div><span></span><p>Date</p></div>
        </div>
      </div>

      <div class="print-only print-end">
        <span>Sheem Steel Construction Company · Inventory Logs · {{ filterLabel }} · Ref. {{ reportRef }}</span>
        <span>Generated {{ printGeneratedAt }}</span>
      </div>

      <!-- BACK TO TOP (phones and tablets only) -->
      <button
        type="button"
        class="back-top"
        :class="{ 'back-top--on': showTop }"
        :inert="showTop ? null : ''"
        aria-label="Back to top"
        @click="scrollToTop"
      >
        <i class="fa-solid fa-arrow-up"></i>
      </button>

    </div>
  </Layout>
</template>

<script setup>
import 'https://code.jquery.com/jquery-3.5.1.min.js'
import 'https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js'
import { ref, computed, watch, onMounted, nextTick, onBeforeUnmount } from 'vue'
import Layout from '@/components/Layout.vue'
import api from '@/api/axios'

/* ════════════════════════════════════════════════════════════
   STATE
════════════════════════════════════════════════════════════ */
const summary = ref({
  total_adjustments: 0,
  total_stock_in: 0,
  total_stock_out: 0,
  manual_adjustments: 0,
  cut_count: 0,
  service_count: 0,
  service_revenue: 0,
  worker_payout: 0,
  owner_share: 0,
  stock_in_by_unit: [],
  stock_out_by_unit: [],
})

// Animated copy of `summary` that drives the KPI cards on screen.
const summaryDisplay = ref({
  total_adjustments: 0,
  total_stock_in: 0,
  total_stock_out: 0,
  manual_adjustments: 0,
  cut_count: 0,
  service_revenue: 0,
})

const recentActivity      = ref([])
const topAdjustedProducts = ref([])
const inventoryLogs       = ref([])
const services            = ref([])

const PAGE_SMALL    = 10
const SVC_PAGE_SIZE = PAGE_SMALL

/* ════════════════════════════════════════════════════════════
   PERIOD FILTER + CALENDAR PICKER  (Day / Month / Year, one or a range)
   The top bar picks a UNIT (Day / Month / Year). Inside the calendar
   dropdown a toggle picks ONE of that unit or a RANGE of them.
   Every mode sends a date_from / date_to range to the API:
     Day   → that day
     Month → 1st – last day
     Year  → Jan 1 – Dec 31
     Range → any start – any end (days, whole months or whole years)
   periodMode is 'day' | 'month' | 'year' | 'range'; rangeUnit remembers
   what a range is made of.
════════════════════════════════════════════════════════════ */
const MODES = [
  { key: 'day',   label: 'Day' },
  { key: 'month', label: 'Month' },
  { key: 'year',  label: 'Year' },
]

const periodMode = ref('month')

const pad = (n) => String(n).padStart(2, '0')
const toDayStr = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const toMonthStr = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}`

function shiftDayStr(dayStr, n) {
  const d = new Date(`${dayStr}T00:00:00`)
  d.setDate(d.getDate() + n)
  return toDayStr(d)
}
function dayDiff(a, b) {
  return Math.round((new Date(`${b}T00:00:00`) - new Date(`${a}T00:00:00`)) / 86400000)
}

// A "month index" is year * 12 + (month - 1).
function monthIdxOf(ym) {
  const [y, m] = String(ym).split('-').map(Number)
  return y * 12 + (m - 1)
}
function idxFirst(i) { return `${Math.floor(i / 12)}-${pad((i % 12) + 1)}-01` }
function idxLast(i)  { return toDayStr(new Date(Math.floor(i / 12), (i % 12) + 1, 0)) }
function lastDayOfMonth(ym) {
  const [y, m] = String(ym).split('-').map(Number)
  return toDayStr(new Date(y, m, 0))
}

// "Nov 8 – 14, 2026" / "Oct 25 – Nov 1, 2026" / "Dec 28, 2026 – Jan 3, 2027" / "Nov 8, 2026"
function formatDateSpan(startStr, endStr) {
  const s = new Date(`${startStr}T00:00:00`)
  const e = new Date(`${endStr}T00:00:00`)
  const mon = (d) => d.toLocaleDateString('en-US', { month: 'short' })
  if (startStr === endStr) return `${mon(s)} ${s.getDate()}, ${s.getFullYear()}`
  if (s.getFullYear() !== e.getFullYear()) {
    return `${mon(s)} ${s.getDate()}, ${s.getFullYear()} – ${mon(e)} ${e.getDate()}, ${e.getFullYear()}`
  }
  if (s.getMonth() !== e.getMonth()) {
    return `${mon(s)} ${s.getDate()} – ${mon(e)} ${e.getDate()}, ${e.getFullYear()}`
  }
  return `${mon(s)} ${s.getDate()} – ${e.getDate()}, ${e.getFullYear()}`
}

const formatShortDate = (dayStr) =>
  new Date(`${dayStr}T00:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
const formatMonthKey = (ym) =>
  new Date(`${ym}-01T00:00:00`).toLocaleDateString('en-US', { month: 'short', year: 'numeric' })

const todayDate  = new Date()
const CUR_DATE   = toDayStr(todayDate)
const CUR_MONTH  = toMonthStr(todayDate)
const CUR_YEAR   = todayDate.getFullYear()
const yearOptions = Array.from({ length: 12 }, (_, i) => CUR_YEAR - i) // newest first (clean 3 × 4 grid)
const MIN_YEAR   = yearOptions[yearOptions.length - 1]

const MIN_DATE         = `${MIN_YEAR}-01-01`
const MAX_RANGE_DAYS   = 366
const MAX_RANGE_MONTHS = 12
const MAX_RANGE_YEARS  = yearOptions.length

const last30Span = () => ({ start: shiftDayStr(CUR_DATE, -29), end: CUR_DATE })
const lastMonthsSpan = (n) => ({
  start: idxFirst(todayDate.getFullYear() * 12 + todayDate.getMonth() - (n - 1)),
  end: CUR_DATE,
})

const selectedDate  = ref(CUR_DATE)
const selectedMonth = ref(CUR_MONTH)
const selectedYear  = ref(CUR_YEAR)
const rangeStart    = ref(last30Span().start)
const rangeEnd      = ref(last30Span().end)
const rangeUnit     = ref('day')

const isFiltering   = ref(false)
const loadError     = ref('')
const lastUpdated   = ref('')

const currentTopLimit = ref(PAGE_SMALL)

// Report actions (Copy / CSV / Print)
const copyState = ref('idle') // 'idle' | 'copying' | 'copied' | 'error'
const csvState  = ref('idle') // 'idle' | 'done'
const printing  = ref(false)
const printAll  = ref(false)  // true while printing: tables show every row
const printGeneratedAt = ref('')

const rangeDays        = computed(() => Math.max(1, dayDiff(rangeStart.value, rangeEnd.value) + 1))
const rangeMonthsCount = computed(() => monthIdxOf(rangeEnd.value.slice(0, 7)) - monthIdxOf(rangeStart.value.slice(0, 7)) + 1)
const rangeYearsCount  = computed(() => Number(rangeEnd.value.slice(0, 4)) - Number(rangeStart.value.slice(0, 4)) + 1)

const activeUnit     = computed(() => (periodMode.value === 'range' ? rangeUnit.value : periodMode.value))
const singleBtnLabel = computed(() => `One ${activeUnit.value}`)
const rangeBtnLabel  = computed(() => `Range of ${activeUnit.value}s`)

// "30 days" / "3 months" / "4 years": how far the ‹ › buttons move a range.
const rangeStepText = computed(() => {
  if (rangeUnit.value === 'year')  return `${rangeYearsCount.value} ${rangeYearsCount.value === 1 ? 'year' : 'years'}`
  if (rangeUnit.value === 'month') return `${rangeMonthsCount.value} ${rangeMonthsCount.value === 1 ? 'month' : 'months'}`
  return `${rangeDays.value} ${rangeDays.value === 1 ? 'day' : 'days'}`
})
const rangeLimitText = computed(() => {
  if (rangeUnit.value === 'year')  return `Up to ${MAX_RANGE_YEARS} years`
  if (rangeUnit.value === 'month') return `Up to ${MAX_RANGE_MONTHS} months`
  return `Up to ${MAX_RANGE_DAYS} days`
})

const periodNoun   = computed(() => ({ day: 'day', month: 'month', year: 'year', range: 'range' }[periodMode.value]))
const currentLabel = computed(() => ({ day: 'Today', month: 'This month', year: 'This year', range: 'Last 30 days' }[periodMode.value]))

const canGoNext = computed(() => {
  if (periodMode.value === 'year')  return selectedYear.value < CUR_YEAR
  if (periodMode.value === 'month') return !!selectedMonth.value && selectedMonth.value < CUR_MONTH
  if (periodMode.value === 'range') return !!rangeEnd.value && rangeEnd.value < CUR_DATE
  return !!selectedDate.value && selectedDate.value < CUR_DATE
})
const canGoPrev = computed(() => {
  if (periodMode.value === 'year')  return selectedYear.value > MIN_YEAR
  if (periodMode.value === 'month') return !!selectedMonth.value && selectedMonth.value > `${MIN_YEAR}-01`
  if (periodMode.value === 'range') return !!rangeStart.value && rangeStart.value > MIN_DATE
  return !!selectedDate.value && selectedDate.value > `${MIN_YEAR}-01-01`
})
// For Range this means "the range reaches today", so it is still in progress.
const isCurrentPeriod = computed(() => !canGoNext.value)

/* Slides a range by its own size, in its own unit, kept between MIN_DATE and today. */
function rangeShifted(delta) {
  const unit = rangeUnit.value

  if (unit === 'year') {
    const n = rangeYearsCount.value
    let endY = Number(rangeEnd.value.slice(0, 4)) + delta * n
    if (endY > CUR_YEAR) endY = CUR_YEAR
    let startY = endY - (n - 1)
    if (startY < MIN_YEAR) {
      startY = MIN_YEAR
      endY = Math.min(startY + (n - 1), CUR_YEAR)
    }
    let end = `${endY}-12-31`
    if (end > CUR_DATE) end = CUR_DATE
    return { start: `${startY}-01-01`, end }
  }

  if (unit === 'month') {
    const n = rangeMonthsCount.value
    const curIdx = todayDate.getFullYear() * 12 + todayDate.getMonth()
    let endIdx = monthIdxOf(rangeEnd.value.slice(0, 7)) + delta * n
    if (endIdx > curIdx) endIdx = curIdx
    let startIdx = endIdx - (n - 1)
    if (startIdx < MIN_YEAR * 12) {
      startIdx = MIN_YEAR * 12
      endIdx = Math.min(startIdx + (n - 1), curIdx)
    }
    let end = idxLast(endIdx)
    if (end > CUR_DATE) end = CUR_DATE
    return { start: idxFirst(startIdx), end }
  }

  const len = rangeDays.value
  let start = shiftDayStr(rangeStart.value, delta * len)
  let end = shiftDayStr(rangeEnd.value, delta * len)
  if (end > CUR_DATE) { end = CUR_DATE; start = shiftDayStr(end, -(len - 1)) }
  if (start < MIN_DATE) { start = MIN_DATE; end = shiftDayStr(start, len - 1) }
  return { start, end }
}

// "2026" / "2023 – 2025" for years, "Nov 2026" / "Jan – Mar 2026" for months, otherwise the date span.
function formatRangeLabel(s, e) {
  if (rangeUnit.value === 'year') {
    const a = s.slice(0, 4)
    const b = e.slice(0, 4)
    return a === b ? a : `${a} – ${b}`
  }
  if (rangeUnit.value === 'month') {
    const a = new Date(`${s}T00:00:00`)
    const b = new Date(`${e}T00:00:00`)
    if (s.slice(0, 7) === e.slice(0, 7)) return a.toLocaleDateString('en-US', { month: 'long', year: 'numeric' })
    const m = (d) => d.toLocaleDateString('en-US', { month: 'short' })
    if (a.getFullYear() === b.getFullYear()) return `${m(a)} – ${m(b)} ${b.getFullYear()}`
    return `${m(a)} ${a.getFullYear()} – ${m(b)} ${b.getFullYear()}`
  }
  return formatDateSpan(s, e)
}

// The start / end days a mode covers (end never past today). Used when switching to Range.
function spanOf(m) {
  let start
  let end
  if (m === 'year') {
    start = `${selectedYear.value}-01-01`
    end = `${selectedYear.value}-12-31`
  } else if (m === 'month') {
    const [yy, mm] = selectedMonth.value.split('-').map(Number)
    start = `${yy}-${pad(mm)}-01`
    end = toDayStr(new Date(yy, mm, 0))
  } else {
    // A single day is a poor range, so Day → Range shows the 7 days ending that day.
    end = selectedDate.value
    start = shiftDayStr(end, -6)
  }
  if (end > CUR_DATE) end = CUR_DATE
  if (start > end) start = end
  return { start, end }
}

// Keeps the pickers pointing at the same moment when the person switches mode.
function syncPickers(from) {
  if (from === 'day' && selectedDate.value) {
    selectedMonth.value = selectedDate.value.slice(0, 7)
    selectedYear.value  = Number(selectedDate.value.slice(0, 4))
  } else if (from === 'month' && selectedMonth.value) {
    selectedYear.value = Number(selectedMonth.value.slice(0, 4))
    selectedDate.value = selectedMonth.value === CUR_MONTH ? CUR_DATE : `${selectedMonth.value}-01`
  } else if (from === 'year') {
    const y = selectedYear.value
    selectedMonth.value = y === CUR_YEAR ? CUR_MONTH : `${y}-01`
    selectedDate.value  = y === CUR_YEAR ? CUR_DATE  : `${y}-01-01`
  } else if (from === 'range' && rangeEnd.value) {
    selectedDate.value  = rangeEnd.value
    selectedMonth.value = rangeEnd.value.slice(0, 7)
    selectedYear.value  = Number(rangeEnd.value.slice(0, 4))
  }
}

/* keepPicker = true is used by the One / Range switch inside the dropdown:
   the dropdown stays open and re-opens on the right grid. */
function setPeriodMode(next, keepPicker = false) {
  if (periodMode.value === next) return
  if (!keepPicker) closePicker()
  if (next === 'range') {
    const span = spanOf(periodMode.value)
    rangeStart.value = span.start
    rangeEnd.value = span.end
  }
  syncPickers(periodMode.value)
  periodMode.value = next
  if (keepPicker && pickerOpen.value) initPickerView()
  applyDateFilter()
}

/* Unit buttons (Day / Month / Year). While a range is showing they keep it a range. */
function setUnit(u) {
  if (activeUnit.value === u) return
  if (periodMode.value === 'range') return setRangeUnit(u)
  return setPeriodMode(u)
}

/* One / Range toggle (inside the dropdown). */
function setSpan(kind, keepPicker = false) {
  if (kind === 'range') {
    if (periodMode.value === 'range') return
    rangeUnit.value = periodMode.value
    setPeriodMode('range', keepPicker)
    return
  }
  if (periodMode.value !== 'range') return
  setPeriodMode(rangeUnit.value, keepPicker)
}

// Re-cuts the current range so it starts / ends on whole months or whole years.
function setRangeUnit(u) {
  if (rangeUnit.value === u) return
  closePicker()
  rangeUnit.value = u
  let s = rangeStart.value
  let e = rangeEnd.value
  if (u === 'month') {
    s = `${s.slice(0, 7)}-01`
    e = lastDayOfMonth(e.slice(0, 7))
  } else if (u === 'year') {
    s = `${s.slice(0, 4)}-01-01`
    e = `${e.slice(0, 4)}-12-31`
  }
  if (e > CUR_DATE) e = CUR_DATE
  if (u !== 'year' && dayDiff(s, e) + 1 > MAX_RANGE_DAYS) {
    const fallback = u === 'month' ? lastMonthsSpan(12) : last30Span()
    s = fallback.start
    e = fallback.end
  }
  rangeStart.value = s
  rangeEnd.value = e
  applyDateFilter()
}

/* ── calendar popover (days → months → years) ──
   Day mode picks a day. Range of days / months / years: tap a start, then an end.
   The range is applied on the second tap. On phones it opens as a bottom sheet. */
const PK_WEEKDAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa']
const MONTH_NAMES = Array.from({ length: 12 }, (_, i) => new Date(2000, i, 1).toLocaleDateString('en-US', { month: 'long' }))
const MONTH_SHORT = Array.from({ length: 12 }, (_, i) => new Date(2000, i, 1).toLocaleDateString('en-US', { month: 'short' }))

const pickerOpen    = ref(false)
const pickerView    = ref('months') // 'days' | 'months' | 'years'
const browseYear    = ref(CUR_YEAR)
const browseMonth   = ref(todayDate.getMonth()) // 0-11
const pickerRoot    = ref(null)
const pickerTrigger = ref(null)

// Range mode: first tap (waiting for the end) and the hovered cell for the live preview.
// Holds 'YYYY-MM-DD' for days, 'YYYY-MM' for months and 'YYYY' for years.
const pkDraftStart = ref(null)
const pkHoverKey   = ref(null)

const pickerDaysMode = computed(() =>
  periodMode.value === 'day' || (periodMode.value === 'range' && rangeUnit.value === 'day')
)
const rangeOfMonths = computed(() => periodMode.value === 'range' && rangeUnit.value === 'month')
const rangeOfYears  = computed(() => periodMode.value === 'range' && rangeUnit.value === 'year')

const showRangeHead = computed(() =>
  periodMode.value === 'range' && (
    rangeUnit.value === 'month' ? pickerView.value === 'months'
    : rangeUnit.value === 'year' ? pickerView.value === 'years'
    : pickerView.value === 'days'
  )
)
const pkHintText = computed(() => {
  const draft = !!pkDraftStart.value
  if (rangeUnit.value === 'year')  return draft ? 'Now tap the end year.' : 'Tap a start year, then an end year.'
  if (rangeUnit.value === 'month') return draft ? 'Now tap the end month.' : 'Tap a start month, then an end month.'
  return draft ? 'Now tap the end date.' : 'Tap a start date, then an end date.'
})

const pickerLabel = computed(() => {
  if (periodMode.value === 'year') return String(selectedYear.value)
  if (periodMode.value === 'month') {
    const [y, m] = (selectedMonth.value || CUR_MONTH).split('-').map(Number)
    return `${MONTH_NAMES[m - 1]} ${y}`
  }
  if (periodMode.value === 'range') return formatRangeLabel(rangeStart.value, rangeEnd.value)
  const d = new Date(`${selectedDate.value || CUR_DATE}T00:00:00`)
  return d.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })
})

// True when `b` is too far from the first tap `a` to stay within the range limit.
function pkFar(a, b) {
  if (rangeUnit.value === 'year') return Math.abs(Number(a) - Number(b)) >= MAX_RANGE_YEARS
  if (rangeUnit.value === 'month') return Math.abs(monthIdxOf(a) - monthIdxOf(b)) >= MAX_RANGE_MONTHS
  return Math.abs(dayDiff(a, b)) >= MAX_RANGE_DAYS
}

function pkKeyOf(dayStr) {
  if (rangeUnit.value === 'year') return dayStr.slice(0, 4)
  if (rangeUnit.value === 'month') return dayStr.slice(0, 7)
  return dayStr
}
function pkFmt(key) {
  if (rangeUnit.value === 'year') return key.slice(0, 4)
  if (rangeUnit.value === 'month') return formatMonthKey(key.slice(0, 7))
  return formatShortDate(key)
}

const pkRangeFrom = computed(() => pkFmt(pkDraftStart.value || pkKeyOf(rangeStart.value)))
const pkRangeTo = computed(() => {
  if (!pkDraftStart.value) return pkFmt(pkKeyOf(rangeEnd.value))
  const h = pkHoverKey.value
  const distinct = rangeUnit.value === 'day' ? h !== pkDraftStart.value : true
  return h && distinct && !pkFar(pkDraftStart.value, h) ? pkFmt(h) : 'Pick end date'
})

function initPickerView() {
  pkDraftStart.value = null
  pkHoverKey.value = null
  if (pickerDaysMode.value) {
    const src = periodMode.value === 'range' ? (rangeEnd.value || CUR_DATE) : (selectedDate.value || CUR_DATE)
    const [y, m] = src.split('-').map(Number)
    browseYear.value = y
    browseMonth.value = m - 1
    pickerView.value = 'days'
  } else if (rangeOfYears.value) {
    browseYear.value = Number(rangeEnd.value.slice(0, 4))
    pickerView.value = 'years'
  } else if (periodMode.value === 'month' || periodMode.value === 'range') {
    const src = periodMode.value === 'range' ? (rangeEnd.value || CUR_DATE) : (selectedMonth.value || CUR_MONTH)
    browseYear.value = Number(src.slice(0, 4))
    pickerView.value = 'months'
  } else {
    browseYear.value = selectedYear.value
    pickerView.value = 'years'
  }
}
function openPicker() {
  initPickerView()
  pickerOpen.value = true
}
function closePicker(refocus = false) {
  if (!pickerOpen.value) return
  pickerOpen.value = false
  pkDraftStart.value = null
  pkHoverKey.value = null
  if (refocus) nextTick(() => pickerTrigger.value && pickerTrigger.value.focus())
}
function togglePicker() { pickerOpen.value ? closePicker() : openPicker() }

function onDocPointer(e) {
  if (pickerOpen.value && pickerRoot.value && !pickerRoot.value.contains(e.target)) {
    pickerOpen.value = false
    pkDraftStart.value = null
    pkHoverKey.value = null
  }
}

const pkTitle = computed(() => {
  if (pickerView.value === 'days')   return `${MONTH_NAMES[browseMonth.value]} ${browseYear.value}`
  if (pickerView.value === 'months') return String(browseYear.value)
  return `${MIN_YEAR} – ${CUR_YEAR}`
})
const pkCanPrev = computed(() => {
  if (pickerView.value === 'days')   return browseYear.value * 12 + browseMonth.value > MIN_YEAR * 12
  if (pickerView.value === 'months') return browseYear.value > MIN_YEAR
  return false
})
const pkCanNext = computed(() => {
  if (pickerView.value === 'days')   return browseYear.value * 12 + browseMonth.value < CUR_YEAR * 12 + todayDate.getMonth()
  if (pickerView.value === 'months') return browseYear.value < CUR_YEAR
  return false
})
function pkShift(delta) {
  if (delta < 0 && !pkCanPrev.value) return
  if (delta > 0 && !pkCanNext.value) return
  if (pickerView.value === 'days') {
    const d = new Date(browseYear.value, browseMonth.value + delta, 1)
    browseYear.value = d.getFullYear()
    browseMonth.value = d.getMonth()
  } else if (pickerView.value === 'months') {
    browseYear.value += delta
  }
}
// Clicking the title zooms out: days → months → years.
function pkUp() {
  if (pickerView.value === 'days') pickerView.value = 'months'
  else if (pickerView.value === 'months') pickerView.value = 'years'
}

function pkHover(key) {
  if (periodMode.value !== 'range' || rangeUnit.value !== 'day' || !pkDraftStart.value) return
  pkHoverKey.value = key
}
function pkHoverMonth(key) {
  if (!rangeOfMonths.value || !pkDraftStart.value) return
  pkHoverKey.value = key
}
function pkHoverYear(y) {
  if (!rangeOfYears.value || !pkDraftStart.value) return
  pkHoverKey.value = y === null || y === undefined ? null : String(y)
}

const pkDayCells = computed(() => {
  const y = browseYear.value
  const m = browseMonth.value
  const count = new Date(y, m + 1, 0).getDate()
  const lead = new Date(y, m, 1).getDay()
  const out = Array(lead).fill(null)
  const rangeMode = periodMode.value === 'range'

  // Range mode: the band to paint. While waiting for the end day it follows the cursor.
  let ra = ''
  let rb = ''
  if (rangeMode) {
    if (pkDraftStart.value) {
      const a = pkDraftStart.value
      const h = pkHoverKey.value || a
      ra = h < a ? h : a
      rb = h < a ? a : h
    } else {
      ra = rangeStart.value
      rb = rangeEnd.value
    }
  }

  for (let d = 1; d <= count; d++) {
    const key = `${y}-${pad(m + 1)}-${pad(d)}`
    const isEdge = rangeMode && (key === ra || key === rb)
    out.push({
      key, d,
      title: new Date(y, m, d).toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }),
      future: key > CUR_DATE,
      tooFar: rangeMode && !!pkDraftStart.value && pkFar(pkDraftStart.value, key),
      today: key === CUR_DATE,
      selected: rangeMode ? isEdge : (periodMode.value === 'day' && key === selectedDate.value),
      inRange: rangeMode && key > ra && key < rb,
      edge: rangeMode && ra !== rb ? (key === ra ? 'start' : key === rb ? 'end' : '') : '',
    })
  }
  return out
})
const pkMonthCells = computed(() => {
  let ra = ''
  let rb = ''
  if (rangeOfMonths.value) {
    if (pkDraftStart.value) {
      const x = pkDraftStart.value
      const h = pkHoverKey.value || x
      ra = h < x ? h : x
      rb = h < x ? x : h
    } else {
      ra = rangeStart.value.slice(0, 7)
      rb = rangeEnd.value.slice(0, 7)
    }
  }
  return MONTH_SHORT.map((label, m) => {
    const key = `${browseYear.value}-${pad(m + 1)}`
    const selected =
      periodMode.value === 'month' ? key === selectedMonth.value
      : periodMode.value === 'day' ? (selectedDate.value || '').startsWith(key)
      : periodMode.value === 'range'
        ? (rangeOfMonths.value ? key === ra || key === rb : (key >= (rangeStart.value || '').slice(0, 7) && key <= (rangeEnd.value || '').slice(0, 7)))
      : false
    return {
      key, m, label,
      title: `${MONTH_NAMES[m]} ${browseYear.value}`,
      future: key > CUR_MONTH,
      tooFar: rangeOfMonths.value && !!pkDraftStart.value && pkFar(pkDraftStart.value, key),
      today: key === CUR_MONTH,
      selected,
      inRange: rangeOfMonths.value && key > ra && key < rb,
      edge: rangeOfMonths.value && ra !== rb ? (key === ra ? 'start' : key === rb ? 'end' : '') : '',
    }
  })
})
const pkYearCells = computed(() => {
  let ra = 0
  let rb = 0
  if (rangeOfYears.value) {
    if (pkDraftStart.value) {
      const x = Number(pkDraftStart.value)
      const h = Number(pkHoverKey.value || x)
      ra = Math.min(h, x)
      rb = Math.max(h, x)
    } else {
      ra = Number(rangeStart.value.slice(0, 4))
      rb = Number(rangeEnd.value.slice(0, 4))
    }
  }
  return [...yearOptions].reverse().map((y) => ({
    y,
    today: y === CUR_YEAR,
    selected: rangeOfYears.value ? y === ra || y === rb : periodMode.value === 'year' ? y === selectedYear.value : y === browseYear.value,
    inRange: rangeOfYears.value && y > ra && y < rb,
    edge: rangeOfYears.value && ra !== rb ? (y === ra ? 'start' : y === rb ? 'end' : '') : '',
    tooFar: rangeOfYears.value && !!pkDraftStart.value && pkFar(pkDraftStart.value, String(y)),
  }))
})

async function pkPickDay(key) {
  if (periodMode.value === 'range') {
    if (!pkDraftStart.value) {
      pkDraftStart.value = key
      pkHoverKey.value = key
      return
    }
    const a = pkDraftStart.value
    rangeStart.value = key < a ? key : a
    rangeEnd.value = key < a ? a : key
    closePicker(true)
    await applyDateFilter()
    return
  }
  selectedDate.value = key
  selectedMonth.value = key.slice(0, 7)
  closePicker(true)
  await applyDateFilter()
}
async function pkPickMonth(m) {
  if (rangeOfMonths.value) {
    const key = `${browseYear.value}-${pad(m + 1)}`
    if (!pkDraftStart.value) {
      pkDraftStart.value = key
      pkHoverKey.value = key
      return
    }
    const a = pkDraftStart.value
    const lo = key < a ? key : a
    const hi = key < a ? a : key
    let e = lastDayOfMonth(hi)
    if (e > CUR_DATE) e = CUR_DATE
    rangeStart.value = `${lo}-01`
    rangeEnd.value = e
    closePicker(true)
    await applyDateFilter()
    return
  }
  if (pickerDaysMode.value) {
    browseMonth.value = m
    pickerView.value = 'days'
    return
  }
  selectedMonth.value = `${browseYear.value}-${pad(m + 1)}`
  closePicker(true)
  await applyDateFilter()
}
async function pkPickYear(y) {
  if (rangeOfYears.value) {
    const key = String(y)
    if (!pkDraftStart.value) {
      pkDraftStart.value = key
      pkHoverKey.value = key
      return
    }
    const a = Number(pkDraftStart.value)
    const lo = Math.min(a, y)
    const hi = Math.max(a, y)
    let e = `${hi}-12-31`
    if (e > CUR_DATE) e = CUR_DATE
    rangeStart.value = `${lo}-01-01`
    rangeEnd.value = e
    closePicker(true)
    await applyDateFilter()
    return
  }
  if (periodMode.value === 'year') {
    selectedYear.value = y
    closePicker(true)
    await applyDateFilter()
    return
  }
  // Day / Month / Range mode: choosing a year opens its months.
  browseYear.value = y
  if (pickerDaysMode.value && y === CUR_YEAR && browseMonth.value > todayDate.getMonth()) browseMonth.value = todayDate.getMonth()
  pickerView.value = 'months'
}
async function pkGoCurrent() {
  closePicker(true)
  await goCurrent()
}

async function shiftPeriod(delta) {
  if (isFiltering.value) return
  if (delta > 0 && !canGoNext.value) return
  if (delta < 0 && !canGoPrev.value) return

  if (periodMode.value === 'year') {
    selectedYear.value += delta
  } else if (periodMode.value === 'month') {
    const [yy, mm] = selectedMonth.value.split('-').map(Number)
    selectedMonth.value = toMonthStr(new Date(yy, mm - 1 + delta, 1))
  } else if (periodMode.value === 'range') {
    const r = rangeShifted(delta)
    rangeStart.value = r.start
    rangeEnd.value = r.end
  } else {
    const d = new Date(`${selectedDate.value}T00:00:00`)
    d.setDate(d.getDate() + delta)
    selectedDate.value = toDayStr(d)
    selectedMonth.value = selectedDate.value.slice(0, 7)
  }
  await applyDateFilter()
}

async function goCurrent() {
  selectedDate.value  = CUR_DATE
  selectedMonth.value = CUR_MONTH
  selectedYear.value  = CUR_YEAR
  const r = last30Span()
  rangeStart.value = r.start
  rangeEnd.value = r.end
  await applyDateFilter()
}

/* ════════════════════════════════════════════════════════════
   PINNED PERIOD BAR + BACK TO TOP
   The app shell's scrolling container has its own top padding, and a sticky
   element stops *inside* that padding. We measure it and offset the bar by
   the same amount so it sits flush against the top edge. The bar's height is
   published as --sticky-h so "jump to section" stops just below it.
════════════════════════════════════════════════════════════ */
const rootEl      = ref(null)
const topBlock    = ref(null)
const periodBar   = ref(null)
const stickyTop   = ref(0)
let barObserver   = null

function findScrollParent(el) {
  let node = el ? el.parentElement : null
  while (node && node !== document.body && node !== document.documentElement) {
    const { overflowY } = getComputedStyle(node)
    if (/(auto|scroll|overlay)/.test(overflowY)) return node
    node = node.parentElement
  }
  return null
}

function updateStickyTop() {
  const scroller = findScrollParent(topBlock.value)
  if (!scroller) { stickyTop.value = 0; return }
  stickyTop.value = -(parseFloat(getComputedStyle(scroller).paddingTop) || 0)
}

function updateStickyHeight() {
  const root = rootEl.value
  const bar = periodBar.value
  if (!root || !bar) return
  const pinned = getComputedStyle(bar).position === 'sticky'
  root.style.setProperty('--sticky-h', `${pinned ? bar.offsetHeight : 0}px`)
}

const showTop = ref(false)
let topScroller = null

function scrollPos() {
  return topScroller ? topScroller.scrollTop : (window.scrollY || document.documentElement.scrollTop || 0)
}
function onTopScroll() {
  showTop.value = scrollPos() > 400
  updateActiveSection()
}
function scrollToTop(e) {
  // Let go of focus first: the button hides itself once the page is back at the top.
  if (e && e.currentTarget && e.currentTarget.blur) e.currentTarget.blur()
  const smooth = !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)
  const opts = { top: 0, behavior: smooth ? 'smooth' : 'auto' }
  if (topScroller) topScroller.scrollTo(opts)
  else window.scrollTo(opts)
}

function onResize() {
  updateStickyTop()
  updateStickyHeight()
}

// Reload the current period (used by the "Try again" button).
async function refresh() {
  await applyDateFilter()
}

/* ════════════════════════════════════════════════════════════
   FORMATTING HELPERS
════════════════════════════════════════════════════════════ */
function num(v) {
  const n = Number(v)
  return Number.isFinite(n) ? n : 0
}
function formatNumber(v) {
  return Math.round(num(v)).toLocaleString()
}
const peso = v => '₱' + num(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const pct  = v => `${Number(num(v).toFixed(1))}%`
const receiptNo = id => `SR-${String(id).padStart(5, '0')}`
const lenText = n => num(n).toLocaleString('en-US', { maximumFractionDigits: 3 })

/* ── CUT PIECES (text form, used by Copy / CSV) ── */
function cutText(item) {
  if (!item?.is_cut) return ''
  if (item.cut_full_length == null || item.cut_sold_length == null) return 'Cut piece · lengths not recorded'
  const u = item.cut_unit ? ' ' + item.cut_unit : ''
  const left = item.cut_remaining_length ?? (num(item.cut_full_length) - num(item.cut_sold_length))
  return `Cut ${lenText(item.cut_sold_length)}${u} from ${lenText(item.cut_full_length)}${u} · ${lenText(left)}${u} left`
}

/* ── LEFTOVER LOG ROWS ──
   History rows written when a leftover is marked used / scrapped / put back.
   The length + unit are stored on the row; older rows are parsed from the note. */
function isRemnantLog(item) {
  return String(item?.type ?? '').startsWith('remnant_')
}

function remnantParts(item) {
  let len  = item.cut_remaining_length
  let unit = item.cut_unit
  if (len == null || !unit) {
    const m = String(item.notes ?? '').match(/Leftover\s+([\d.,]+)\s*([^\s(]*)/)
    if (m) {
      if (len == null) len = m[1].replace(/,/g, '')
      if (!unit) unit = m[2]
    }
  }
  return { len, unit: unit || '' }
}

function remnantText(item) {
  if (!isRemnantLog(item)) return ''
  const { len, unit } = remnantParts(item)
  const src = item.SaleID ? ` · from ${receiptNo(item.SaleID)}` : ''
  if (len == null) return `Leftover piece${src}`
  return `${lenText(len)}${unit ? ' ' + unit : ''} leftover${src}`
}

/* ── QUANTITY CELL ──
   One structured object per log row:
   - normal rows:   "+50 pcs" / "-3 pcs"
   - cut sales:     "-1 pc" + Sold / Left over / Full piece lengths
   - leftover rows: "-11 in" (used) + source receipt */
function qtyInfo(item) {
  const tone = item.type === 'stock_in' ? 'in' : item.type === 'stock_out' ? 'out' : 'neutral'

  if (isRemnantLog(item)) {
    const kind = String(item.type).slice(8)
    const { len, unit } = remnantParts(item)
    const details = []
    if (item.SaleID) details.push({ label: 'From sale', value: receiptNo(item.SaleID) })
    // "Leftover used" is a stock out of that leftover, so it is shown as a minus.
    const sign = kind === 'used' ? '-' : ''
    return {
      tone: kind === 'used' || kind === 'scrapped' ? 'out' : kind === 'available' ? 'in' : 'neutral',
      main: len == null ? 'Leftover piece' : `${sign}${lenText(len)}${unit ? ' ' + unit : ''}`,
      caption: kind === 'used' ? 'Leftover marked used'
             : kind === 'scrapped' ? 'Leftover scrapped'
             : kind === 'available' ? 'Leftover put back' : 'Leftover update',
      details,
    }
  }

  const main = num(item.quantity) === 0
    ? '0'
    : formatQty(item.quantity, item.Unit, { signed: true, type: item.type })

  if (item.is_cut) {
    if (item.cut_full_length == null || item.cut_sold_length == null) {
      return { tone, main, caption: 'Cut sale', details: [{ label: 'Lengths', value: 'not recorded' }] }
    }
    const u = item.cut_unit ? ' ' + item.cut_unit : ''
    const left = item.cut_remaining_length ?? (num(item.cut_full_length) - num(item.cut_sold_length))
    return {
      tone,
      main,
      caption: 'Cut sale',
      details: [
        { label: 'Sold',       value: `${lenText(item.cut_sold_length)}${u}` },
        { label: 'Left over',  value: `${lenText(left)}${u}` },
        { label: 'Full piece', value: `${lenText(item.cut_full_length)}${u}` },
      ],
    }
  }

  return { tone, main, caption: '', details: [] }
}

// "Leftover used" counts as a stock out, so it is grouped under the Stock out type.
const isLeftoverUsed = (item) => item?.type === 'remnant_used'

function typePill(item) {
  if (isLeftoverUsed(item)) return { label: typeText('stock_out'), tone: 'out' }
  const tone = item.type === 'stock_in' ? 'in' : item.type === 'stock_out' ? 'out' : 'neutral'
  return { label: typeText(item.type), tone }
}

const withQty = (row) => ({ ...row, qty_info: qtyInfo(row), type_pill: typePill(row) })

/* ── LATEST ACTIVITY FEED + SECTION JUMP BAR ── */
const FEED_LIMIT = 6
const feedItems = computed(() => recentActivity.value.slice(0, FEED_LIMIT))

// "Today" / "Yesterday" / "Mon, Nov 9": groups the feed by day so it scans faster.
function dayLabel(raw) {
  const d = parseLocal(raw)
  if (!d) return 'Earlier'
  const key = toDayStr(d)
  if (key === CUR_DATE) return 'Today'
  if (key === shiftDayStr(CUR_DATE, -1)) return 'Yesterday'
  return d.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' })
}
const feedGroups = computed(() => {
  const out = []
  feedItems.value.forEach((item) => {
    const label = dayLabel(item.created_at)
    let g = out[out.length - 1]
    if (!g || g.label !== label) { g = { label, items: [] }; out.push(g) }
    g.items.push(item)
  })
  return out
})

// Two letters for the product avatar ("Colored Roof" -> "CR", "Wipes" -> "WI").
function initials(name) {
  const words = String(name ?? '').trim().split(/\s+/).filter(Boolean)
  if (!words.length) return '•'
  if (words.length === 1) return words[0].slice(0, 2).toUpperCase()
  return (words[0][0] + words[1][0]).toUpperCase()
}

/* ── PERIOD SNAPSHOT ── */
const snapshot = computed(() => {
  const s = summary.value
  const inn = num(s.total_stock_in)
  const out = num(s.total_stock_out)
  const tot = inn + out
  const inPct = tot ? Math.round((inn / tot) * 100) : 0
  const top = topAdjustedProducts.value[0]
  return {
    inn, out, net: inn - out, hasData: tot > 0,
    inPct, outPct: tot ? 100 - inPct : 0,
    total: num(s.total_adjustments),
    manual: num(s.manual_adjustments),
    cut: num(s.cut_count),
    topName: top ? top.ProductName : '',
  }
})

// Same order as the sections on the page.
const sectionNav = computed(() => [
  { id: 'sec-top',      label: 'Top adjusted',   icon: 'fa-ranking-star',       count: topAdjustedProducts.value.length },
  { id: 'sec-latest',   label: 'Latest',         icon: 'fa-clock-rotate-left',  count: feedItems.value.length },
  { id: 'sec-services', label: 'Extra services', icon: 'fa-screwdriver-wrench', count: services.value.length },
  { id: 'history',      label: 'All history',    icon: 'fa-list',               count: inventoryLogs.value.length, modal: true },
])

/* Which section the person is reading (highlights its chip in the jump bar). */
const activeSection = ref('sec-top')
function updateActiveSection() {
  const root = rootEl.value
  const pinned = root ? parseFloat(getComputedStyle(root).getPropertyValue('--sticky-h')) || 0 : 0
  const limit = pinned + 120
  let current = sectionNav.value[0] ? sectionNav.value[0].id : ''
  for (const n of sectionNav.value) {
    const el = document.getElementById(n.id)
    if (el && el.getBoundingClientRect().top <= limit) current = n.id
  }
  activeSection.value = current
}

// Stock in minus stock out for one Top Adjusted row.
function netInfo(item) {
  const n = num(item.total_stock_in) - num(item.total_stock_out)
  return {
    n,
    text: (n > 0 ? '+' : n < 0 ? '-' : '') + formatQty(Math.abs(n), item.Unit),
    cls: n > 0 ? 'cell-positive' : n < 0 ? 'cell-negative' : 'cell-muted',
  }
}

/* ── EXTRA SERVICES: totals + paging ── */
const serviceTotals = computed(() => ({
  fee:    services.value.reduce((s, r) => s + num(r.Fee), 0),
  worker: services.value.reduce((s, r) => s + num(r.WorkerAmount), 0),
  owner:  services.value.reduce((s, r) => s + num(r.OwnerAmount), 0),
}))

const svcPage  = ref(1)
const svcPages = computed(() => Math.max(1, Math.ceil(services.value.length / SVC_PAGE_SIZE)))
const svcFrom  = computed(() => (services.value.length ? (svcPage.value - 1) * SVC_PAGE_SIZE + 1 : 0))
const svcTo    = computed(() => Math.min(svcPage.value * SVC_PAGE_SIZE, services.value.length))
// While printing, every service is listed so nothing is cut off the paper.
const visibleServices = computed(() => {
  if (printAll.value) return services.value
  const start = (svcPage.value - 1) * SVC_PAGE_SIZE
  return services.value.slice(start, start + SVC_PAGE_SIZE)
})

/* ── UNITS ── */
const UNIT_LABELS = {
  pc: 'pcs', pcs: 'pcs', piece: 'pcs', pieces: 'pcs',
  kg: 'kg', kgs: 'kg', kilogram: 'kg', kilograms: 'kg',
  g: 'g', gram: 'g', grams: 'g',
  ton: 'ton', tons: 'ton', tonne: 'ton',
  m: 'm', meter: 'm', meters: 'm', metre: 'm', metres: 'm',
  cm: 'cm', mm: 'mm', ft: 'ft', feet: 'ft',
  l: 'L', liter: 'L', liters: 'L', litre: 'L', litres: 'L',
  box: 'box', boxes: 'box',
  bag: 'bag', bags: 'bag',
  roll: 'roll', rolls: 'roll',
  set: 'set', sets: 'set',
  sheet: 'sheet', sheets: 'sheet',
  bundle: 'bundle', bundles: 'bundle',
  pail: 'pail', pails: 'pail',
  can: 'can', cans: 'can',
}

function unitLabel(raw, qty = 2) {
  const key = String(raw ?? '').trim().toLowerCase()
  if (!key) return ''
  const label = UNIT_LABELS[key] ?? String(raw).trim()
  if (label === 'pcs' && Math.abs(num(qty)) === 1) return 'pc'
  return label
}

function formatQty(value, unit, { signed = false, type = null } = {}) {
  const n = num(value)
  const text = Math.abs(n).toLocaleString('en-US', { maximumFractionDigits: 3 })
  let sign = ''
  if (signed) {
    if (type === 'stock_in') sign = '+'
    else if (type === 'stock_out') sign = '-'
    else sign = n < 0 ? '-' : ''
  }
  const u = unitLabel(unit, n)
  return `${sign}${text}${u ? ' ' + u : ''}`
}

// Plain-text quantity (used by Copy). Leftover status changes move no whole pieces.
function logQty(item) {
  if (num(item.quantity) === 0) return '—'
  return formatQty(item.quantity, item.Unit, { signed: true, type: item.type })
}

/** "remnant_used" -> "Leftover used", "stock_out" -> "stock out" (CSS capitalises it). */
function typeText(t) {
  const v = String(t ?? '')
  return v.startsWith('remnant_') ? 'Leftover ' + v.slice(8) : v.replace(/_/g, ' ')
}

function hasUnitTotals(list) {
  return Array.isArray(list) && list.length > 0
}

function totalsText(list, fallbackTotal, sign) {
  if (hasUnitTotals(list)) {
    return list.map((u) => `${sign}${formatQty(u.total, u.unit)}`).join(', ')
  }
  return `${sign}${fallbackTotal}`
}

/* ════════════════════════════════════════════════════════════
   SUMMARY CARDS (compact + clickable)
   Movement cards open the history modal (pre-filtered);
   Service Fees jumps to the Extra Services section.
════════════════════════════════════════════════════════════ */
const kpiCards = computed(() => {
  const s = summaryDisplay.value
  return [
    { key: 'adj',    label: 'Total adjustments',  value: formatNumber(s.total_adjustments),    icon: 'fa-sliders',               color: 'orange', featured: true,
      target: 'history', filter: 'all',       hint: 'Open all inventory logs', action: 'View history' },
    { key: 'in',     label: 'Total stock in',     value: '+' + formatNumber(s.total_stock_in),  icon: 'fa-download',              color: 'green',  tone: 'green',
      target: 'history', filter: 'stock_in',  hint: 'Open stock in logs', action: 'View stock in' },
    { key: 'out',    label: 'Total stock out',    value: '-' + formatNumber(s.total_stock_out), icon: 'fa-arrow-up-from-bracket', color: 'red',    tone: 'red', alert: true,
      target: 'history', filter: 'stock_out', hint: 'Open stock out logs', action: 'View stock out' },
    { key: 'manual', label: 'Manual adjustments', value: formatNumber(s.manual_adjustments),    icon: 'fa-pen-to-square',         color: 'violet', tone: 'violet',
      target: 'history', filter: 'all',       hint: 'Open all inventory logs', action: 'View history' },
    { key: 'cut',    label: 'Cut pieces sold',    value: formatNumber(s.cut_count),             icon: 'fa-scissors',              color: 'orange',
      target: 'history', filter: 'cut',       hint: 'Open cut sales', action: 'View cut sales' },
    { key: 'svc',    label: 'Service fees',       value: peso(s.service_revenue),               icon: 'fa-screwdriver-wrench',    color: 'green',  tone: 'green',
      target: 'sec-services', filter: null,    hint: 'Go to extra services', action: 'View services' },
  ].map((c) => ({ ...c, zero: /^[+-]?₱?0(\.0+)?$/.test(c.value) }))
})

function onKpiClick(c) {
  if (c.target === 'history') openHistory(c.filter || 'all')
  else jumpTo(c.target)
}

// Highlight flash on the section we just jumped to
const flashId = ref('')
let flashTimer = null

async function jumpTo(id) {
  await nextTick()
  const el = document.getElementById(id)
  if (!el) return
  activeSection.value = id
  const smooth = !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)
  el.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'start' })
  flashId.value = id
  clearTimeout(flashTimer)
  flashTimer = setTimeout(() => { flashId.value = '' }, 1600)
}

/* ── BREAKDOWN MODAL (opened from the history modal for Stock In / Stock Out) ──
   Each product shows its total, then one line per size (VariantLabel). */
const breakdown = ref({ open: false, type: 'stock_in' })

function openBreakdown(type) { breakdown.value = { open: true, type } }
function closeBreakdown() { breakdown.value.open = false }

/* ── ALL HISTORY MODAL ──
   Every movement of the period with quick filters and a search box.
   Rows are added 50 at a time so a long period stays fast. */
const HISTORY_PAGE = 50
const histModal = ref({ open: false, filter: 'all', q: '', sort: 'newest', limit: HISTORY_PAGE })
let histOpener = null // the element that opened the modal, so focus goes back to it on close
const histSearchEl = ref(null)

const LOG_FILTERS = [
  { key: 'all',       label: 'All' },
  { key: 'stock_in',  label: 'Stock in' },
  { key: 'stock_out', label: 'Stock out' },
  { key: 'cut',       label: 'Cut sales' },
]
const logCounts = computed(() => {
  const l = inventoryLogs.value
  return {
    all: l.length,
    stock_in: l.filter((i) => i.type === 'stock_in').length,
    stock_out: l.filter((i) => i.type === 'stock_out').length,
    cut: l.filter((i) => i.is_cut).length,
  }
})

function openHistory(filter = 'all', query = '') {
  histOpener = document.activeElement
  histModal.value = {
    open: true,
    filter: typeof filter === 'string' ? filter : 'all',
    q: typeof query === 'string' ? query : '',
    sort: 'newest',
    limit: HISTORY_PAGE,
  }
  // Keyboard users land straight in the search box; touch users are left alone so the keyboard doesn't pop up.
  nextTick(() => {
    if (histSearchEl.value && window.matchMedia && window.matchMedia('(hover: hover)').matches) histSearchEl.value.focus()
  })
}
function closeHistory() {
  if (!histModal.value.open) return
  histModal.value.open = false
  nextTick(() => {
    if (histOpener && histOpener.focus && document.contains(histOpener)) histOpener.focus()
    histOpener = null
  })
}
function setHistoryFilter(key) { histModal.value.filter = key; histModal.value.limit = HISTORY_PAGE }
function onHistorySearch() { histModal.value.limit = HISTORY_PAGE }
function showMoreHistory() { histModal.value.limit += HISTORY_PAGE }
function clearHistorySearch() {
  histModal.value.q = ''
  histModal.value.limit = HISTORY_PAGE
  if (histSearchEl.value) histSearchEl.value.focus()
}
function resetHistoryFilters() {
  histModal.value.filter = 'all'
  histModal.value.q = ''
  histModal.value.limit = HISTORY_PAGE
}

const historyAll = computed(() => {
  const f = histModal.value.filter
  const q = String(histModal.value.q || '').trim().toLowerCase()
  const list = inventoryLogs.value.filter((i) => {
    if (f === 'stock_in' && i.type !== 'stock_in') return false
    if (f === 'stock_out' && i.type !== 'stock_out') return false
    if (f === 'cut' && !i.is_cut) return false
    if (!q) return true
    const hay = [i.ProductName, i.SKU, i.VariantLabel, i.CategoryName, i.notes, i.type_pill?.label, i.qty_info?.caption]
      .filter(Boolean).join(' ').toLowerCase()
    return hay.includes(q)
  })
  const dir = histModal.value.sort === 'oldest' ? 1 : -1
  return [...list].sort((a, b) => String(a.created_at).localeCompare(String(b.created_at)) * dir)
})
const historyRows = computed(() => historyAll.value.slice(0, histModal.value.limit))

// Esc closes the top-most layer first: picker → breakdown → history.
function onEscKey(e) {
  if (e.key !== 'Escape') return
  if (pickerOpen.value) closePicker(true)
  else if (breakdown.value.open) closeBreakdown()
  else if (histModal.value.open) closeHistory()
}

// Freeze the page behind an open modal so it doesn't scroll underneath.
const anyModalOpen = computed(() => histModal.value.open || breakdown.value.open)
watch(anyModalOpen, (open) => {
  const el = topScroller || document.body
  el.style.overflow = open ? 'hidden' : ''
})

const breakdownTitle = computed(() =>
  breakdown.value.type === 'stock_in' ? 'Stock in breakdown' : 'Stock out breakdown'
)

const breakdownRows = computed(() => {
  const map = new Map()

  inventoryLogs.value
    .filter((l) => l.type === breakdown.value.type)
    .forEach((l) => {
      const unit = unitLabel(l.Unit, 2)
      const key  = `${l.ProductID ?? l.ProductName}|${l.SKU}|${unit}`
      const qty  = Math.abs(num(l.quantity))

      if (!map.has(key)) {
        map.set(key, { key, name: l.ProductName, sku: l.SKU, unit, count: 0, total: 0, variants: new Map() })
      }
      const row = map.get(key)
      row.count += 1
      row.total += qty

      // Group by size. Logs without a size are not listed separately.
      const label = String(l.VariantLabel ?? '').trim()
      if (!label) return

      const vKey = `${l.VariantID ?? ''}|${label}`
      if (!row.variants.has(vKey)) {
        row.variants.set(vKey, { key: vKey, label, price: null, count: 0, total: 0, cutCount: 0 })
      }
      const v = row.variants.get(vKey)
      v.count += 1
      v.total += qty
      if (l.is_cut) v.cutCount += 1
      if (l.VariantPrice != null && v.price == null) v.price = l.VariantPrice
    })

  return [...map.values()]
    .map((r) => ({
      ...r,
      variants: [...r.variants.values()].sort((a, b) => b.total - a.total),
    }))
    .sort((a, b) => b.total - a.total)
})

const breakdownByUnit = computed(() => {
  const map = new Map()
  breakdownRows.value.forEach((r) => {
    map.set(r.unit, (map.get(r.unit) || 0) + r.total)
  })
  return [...map.entries()].map(([unit, total]) => ({ unit, total }))
})

function animateSummaryTo(target, duration = 750) {
  const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
  const keys = Object.keys(summaryDisplay.value)
  if (reduce) {
    keys.forEach((key) => { summaryDisplay.value[key] = num(target[key]) })
    return
  }
  const start = performance.now()
  const from = { ...summaryDisplay.value }
  const tick = (now) => {
    const progress = Math.min((now - start) / duration, 1)
    const eased = 1 - Math.pow(1 - progress, 3)
    keys.forEach((key) => {
      const f = num(from[key])
      const t = num(target[key])
      summaryDisplay.value[key] = f + (t - f) * eased
    })
    if (progress < 1) {
      requestAnimationFrame(tick)
    } else {
      keys.forEach((key) => { summaryDisplay.value[key] = num(target[key]) })
    }
  }
  requestAnimationFrame(tick)
}

// The date range sent to the API for the selected period.
function computeRange() {
  if (periodMode.value === 'year') {
    const y = selectedYear.value
    return { from: `${y}-01-01`, to: `${y}-12-31` }
  }
  if (periodMode.value === 'month') {
    const [year, month] = selectedMonth.value.split('-').map(Number)
    const lastDay = new Date(year, month, 0).getDate()
    return { from: `${selectedMonth.value}-01`, to: `${selectedMonth.value}-${pad(lastDay)}` }
  }
  if (periodMode.value === 'range') {
    return { from: rangeStart.value, to: rangeEnd.value }
  }
  return { from: selectedDate.value, to: selectedDate.value }
}

const filterLabel = computed(() => {
  if (periodMode.value === 'year') return selectedYear.value ? String(selectedYear.value) : 'All Time'
  if (periodMode.value === 'month') {
    if (!selectedMonth.value) return 'All Time'
    const [year, month] = selectedMonth.value.split('-').map(Number)
    return new Date(year, month - 1, 1).toLocaleString('en-US', { month: 'long', year: 'numeric' })
  }
  if (periodMode.value === 'range') {
    return rangeStart.value && rangeEnd.value ? formatRangeLabel(rangeStart.value, rangeEnd.value) : 'All Time'
  }
  if (!selectedDate.value) return 'All Time'
  return new Date(`${selectedDate.value}T00:00:00`).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })
})

/* ── PRINT: document reference + opening paragraph ── */
// e.g. IL-M-202611 / IL-D-20261111 / IL-Y-2026 / IL-R-20261101-20261124
const reportRef = computed(() => {
  const code = { day: 'D', month: 'M', year: 'Y', range: 'R' }[periodMode.value]
  const key =
    periodMode.value === 'year' ? String(selectedYear.value)
    : periodMode.value === 'month' ? String(selectedMonth.value || '').replace('-', '')
    : periodMode.value === 'range' ? `${String(rangeStart.value || '').replace(/-/g, '')}-${String(rangeEnd.value || '').replace(/-/g, '')}`
    : String(selectedDate.value || '').replace(/-/g, '')
  return `IL-${code}-${key}`
})

const execSummary = computed(() => {
  const s = summary.value
  const n = num(s.total_adjustments)
  if (!n && !services.value.length) {
    return `No inventory movements were recorded for ${filterLabel.value}.${isCurrentPeriod.value ? ' This period is still in progress.' : ''}`
  }
  const parts = [
    `For ${filterLabel.value}, ${formatNumber(n)} inventory ${n === 1 ? 'adjustment was' : 'adjustments were'} logged. Stock in totalled ${totalsText(s.stock_in_by_unit, formatNumber(s.total_stock_in), '+')} and stock out totalled ${totalsText(s.stock_out_by_unit, formatNumber(s.total_stock_out), '-')}.`,
  ]
  if (num(s.manual_adjustments)) parts.push(`${formatNumber(s.manual_adjustments)} ${num(s.manual_adjustments) === 1 ? 'was a manual adjustment' : 'were manual adjustments'}.`)
  if (num(s.cut_count)) parts.push(`${formatNumber(s.cut_count)} cut ${num(s.cut_count) === 1 ? 'piece was' : 'pieces were'} sold.`)
  if (num(s.service_revenue) > 0) parts.push(`Extra services brought in ${peso(s.service_revenue)} (owner share ${peso(s.owner_share)}, worker payout ${peso(s.worker_payout)}).`)
  const top = topAdjustedProducts.value[0]
  if (top) parts.push(`Most active product: ${top.ProductName} (${top.adjustment_count} ${num(top.adjustment_count) === 1 ? 'adjustment' : 'adjustments'}).`)
  if (isCurrentPeriod.value) parts.push('Figures are partial because the period is still in progress.')
  return parts.join(' ')
})

/* ── DATE HELPERS ── */
// A row logged when a product is first created (opening stock).
function isNewProduct(item) {
  return item?.notes === 'New product added'
}

// Backend sends naive local (Asia/Manila) datetime strings, so parse the parts directly.
function parseLocal(raw) {
  const match = String(raw ?? '').match(/(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})/)
  if (!match) return null
  const [, year, month, day, hour, minute, second] = match.map(Number)
  return new Date(year, month - 1, day, hour, minute, second)
}

function formatLocalDate(raw) {
  if (!raw) return ''
  const d = parseLocal(raw)
  if (!d) return raw
  return d.toLocaleString('en-US', {
    year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true,
  })
}

// Split date / time so the Date column stays narrow ("Nov 6, 2026" over "3:45 PM").
function dateOnly(raw) {
  if (!raw) return ''
  const d = parseLocal(raw)
  return d ? d.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' }) : String(raw)
}
function timeOnly(raw) {
  const d = parseLocal(raw)
  return d ? d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', hour12: true }) : ''
}

async function loadInventoryLogs({ topLimit = PAGE_SMALL, dateFromVal = null, dateToVal = null } = {}) {
  loadError.value = ''
  try {
    const res = await api.get('/api/inventory/logs', {
      params: {
        top_limit: topLimit,
        date_from: dateFromVal || undefined,
        date_to:   dateToVal   || undefined,
      },
    })
    summary.value = {
      stock_in_by_unit: [],
      stock_out_by_unit: [],
      ...res.data.summary,
    }
    recentActivity.value      = (res.data.recent_activity ?? []).map(withQty)
    topAdjustedProducts.value = res.data.top_adjusted_products ?? []
    inventoryLogs.value       = (res.data.inventory_logs ?? []).map(withQty)
    services.value            = res.data.services ?? []
    svcPage.value             = 1

    lastUpdated.value = new Date().toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' })
    animateSummaryTo(summary.value)
  } catch (err) {
    console.error('Inventory logs API error:', err)
    loadError.value = err?.response?.data?.message || 'Could not load these logs. Check your connection and try again.'
  }
}

/* ════════════════════════════════════════════════════════════
   REPORT ACTIONS: Copy / CSV / Print
════════════════════════════════════════════════════════════ */
function buildReportText() {
  const lines = []
  lines.push(`Inventory Logs — ${filterLabel.value}`)
  lines.push('')

  lines.push('Inventory Activity Summary')
  lines.push(`  Total Adjustments: ${summary.value.total_adjustments}`)
  lines.push(`  Total Stock In: ${totalsText(summary.value.stock_in_by_unit, summary.value.total_stock_in, '+')}`)
  lines.push(`  Total Stock Out: ${totalsText(summary.value.stock_out_by_unit, summary.value.total_stock_out, '-')}`)
  lines.push(`  Manual Adjustments: ${summary.value.manual_adjustments}`)
  lines.push(`  Cut Pieces Sold: ${summary.value.cut_count}`)
  lines.push(`  Service Fees: ${peso(summary.value.service_revenue)} (worker ${peso(summary.value.worker_payout)}, owner ${peso(summary.value.owner_share)})`)
  lines.push('')

  const logLine = (item, withCategory) =>
    `  ${item.ProductName} (${item.SKU})${item.VariantLabel ? ' – ' + item.VariantLabel : ''} — ${withCategory ? item.CategoryName + ', ' : ''}${item.type}${isNewProduct(item) ? ' [New]' : ''}${item.is_cut ? ' [' + cutText(item) + ']' : ''}${isRemnantLog(item) ? ' [' + remnantText(item) + ']' : ''}, qty ${logQty(item)}, ${formatLocalDate(item.created_at)}${item.notes ? ` — ${item.notes}` : ''}`

  lines.push('Recent Activity')
  if (recentActivity.value.length) recentActivity.value.forEach((item) => lines.push(logLine(item, false)))
  else lines.push('  No recent activity recorded.')
  lines.push('')

  lines.push('Top Adjusted Products')
  if (topAdjustedProducts.value.length) {
    topAdjustedProducts.value.forEach((item) => {
      lines.push(
        `  ${item.ProductName} (${item.SKU}) — ${item.adjustment_count} adjustments, +${formatQty(item.total_stock_in, item.Unit)} in / -${formatQty(item.total_stock_out, item.Unit)} out`
      )
    })
  } else {
    lines.push('  No adjustment data recorded.')
  }
  lines.push('')

  lines.push('Extra Services')
  if (services.value.length) {
    services.value.forEach((s) => {
      lines.push(
        `  ${receiptNo(s.SaleID)} — ${s.Description}: ${peso(s.Fee)} | worker ${s.WorkerName} ${peso(s.WorkerAmount)} (${pct(s.WorkerPct)}) | owner ${peso(s.OwnerAmount)} (${pct(s.OwnerPct)})`
      )
    })
  } else {
    lines.push('  No extra services recorded.')
  }
  lines.push('')

  lines.push('Full Inventory Logs')
  if (inventoryLogs.value.length) inventoryLogs.value.forEach((item) => lines.push(logLine(item, true)))
  else lines.push('  No logs recorded.')

  return lines.join('\n')
}

function csvEscape(value) {
  const s = String(value ?? '')
  return /[",\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s
}

function buildReportCSV() {
  const rows = []
  rows.push(['Inventory Logs', filterLabel.value])
  if (periodMode.value === 'range') {
    rows.push(['Range of', `${rangeUnit.value}s`])
    rows.push(['Range start', rangeStart.value])
    rows.push(['Range end', rangeEnd.value])
    rows.push(['Days in range', rangeDays.value])
  }
  rows.push([])

  rows.push(['Inventory Activity Summary'])
  rows.push(['Total Adjustments', summary.value.total_adjustments])
  if (hasUnitTotals(summary.value.stock_in_by_unit)) {
    summary.value.stock_in_by_unit.forEach((u) => rows.push(['Total Stock In', u.total, unitLabel(u.unit)]))
  } else {
    rows.push(['Total Stock In', summary.value.total_stock_in])
  }
  if (hasUnitTotals(summary.value.stock_out_by_unit)) {
    summary.value.stock_out_by_unit.forEach((u) => rows.push(['Total Stock Out', u.total, unitLabel(u.unit)]))
  } else {
    rows.push(['Total Stock Out', summary.value.total_stock_out])
  }
  rows.push(['Manual Adjustments', summary.value.manual_adjustments])
  rows.push(['Cut Pieces Sold', summary.value.cut_count])
  rows.push(['Service Fees', summary.value.service_revenue])
  rows.push(['Worker Payout', summary.value.worker_payout])
  rows.push(['Owner Share', summary.value.owner_share])
  rows.push([])

  rows.push(['Recent Activity'])
  rows.push(['Product', 'SKU', 'Size', 'Type', 'New', 'Quantity', 'Unit', 'Cut', 'Leftover', 'Date', 'Notes'])
  recentActivity.value.forEach((item) => {
    rows.push([item.ProductName, item.SKU, item.VariantLabel || '', item.type, isNewProduct(item) ? 'Yes' : '', item.quantity, unitLabel(item.Unit, item.quantity), cutText(item), remnantText(item), formatLocalDate(item.created_at), item.notes || ''])
  })
  rows.push([])

  rows.push(['Top Adjusted Products'])
  rows.push(['Product', 'SKU', 'Unit', 'Adjustments', 'Total Stock In', 'Total Stock Out'])
  topAdjustedProducts.value.forEach((item) => {
    rows.push([item.ProductName, item.SKU, unitLabel(item.Unit), item.adjustment_count, item.total_stock_in, item.total_stock_out])
  })
  rows.push([])

  rows.push(['Extra Services'])
  rows.push(['Date', 'Receipt', 'Service', 'Fee', 'Worker', 'Worker Amount', 'Worker %', 'Owner Amount', 'Owner %'])
  services.value.forEach((s) => {
    rows.push([s.SaleDate, receiptNo(s.SaleID), s.Description, s.Fee, s.WorkerName, s.WorkerAmount, s.WorkerPct, s.OwnerAmount, s.OwnerPct])
  })
  rows.push([])

  rows.push(['Full Inventory Logs'])
  rows.push(['Product', 'SKU', 'Size', 'Category', 'Type', 'New', 'Quantity', 'Unit', 'Cut', 'Leftover', 'Date', 'Notes'])
  inventoryLogs.value.forEach((item) => {
    rows.push([item.ProductName, item.SKU, item.VariantLabel || '', item.CategoryName, item.type, isNewProduct(item) ? 'Yes' : '', item.quantity, unitLabel(item.Unit, item.quantity), cutText(item), remnantText(item), formatLocalDate(item.created_at), item.notes || ''])
  })

  return rows.map((r) => r.map(csvEscape).join(',')).join('\n')
}

function reportFileSlug() {
  const fallback =
    periodMode.value === 'year' ? selectedYear.value
    : periodMode.value === 'month' ? selectedMonth.value
    : periodMode.value === 'range' ? `${rangeStart.value}_to_${rangeEnd.value}`
    : selectedDate.value
  const base = filterLabel.value || fallback
  return `inventory-logs-${String(base).replace(/[^a-z0-9]+/gi, '-').toLowerCase()}`
}

async function copyReport() {
  if (copyState.value === 'copying') return
  copyState.value = 'copying'
  try {
    const text = buildReportText()
    if (navigator.clipboard && navigator.clipboard.writeText) {
      await navigator.clipboard.writeText(text)
    } else {
      const textarea = document.createElement('textarea')
      textarea.value = text
      textarea.style.position = 'fixed'
      textarea.style.opacity = '0'
      document.body.appendChild(textarea)
      textarea.select()
      document.execCommand('copy')
      document.body.removeChild(textarea)
    }
    copyState.value = 'copied'
  } catch (err) {
    console.error('Copy report failed:', err)
    copyState.value = 'error'
  } finally {
    setTimeout(() => { copyState.value = 'idle' }, 1800)
  }
}

function exportCSV() {
  try {
    const csv = buildReportCSV()
    const blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `${reportFileSlug()}.csv`
    document.body.appendChild(a)
    a.click()
    document.body.removeChild(a)
    URL.revokeObjectURL(url)
    csvState.value = 'done'
    setTimeout(() => { csvState.value = 'idle' }, 1800)
  } catch (err) {
    console.error('CSV export failed:', err)
  }
}

/* ── PRINT ──
   The Extra Services list is paginated on screen. For paper it is switched
   to "show all" first so nothing is cut off, then put back after the print
   dialog closes. The full movement list is built only while printing. */
async function printReport() {
  if (printing.value) return
  printing.value = true
  try {
    closePicker()
    closeBreakdown()
    closeHistory()
    printGeneratedAt.value = new Date().toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' })
    printAll.value = true
    await nextTick()
    // One extra frame so the expanded rows are painted before the dialog opens.
    await new Promise((r) => requestAnimationFrame(r))
    window.print()
  } finally {
    printing.value = false
  }
}

function restoreAfterPrint() {
  printAll.value = false
}

/* ────────────────────────────────────────────────────────────
   DataTables + Vue: never patch a live DataTable against
   Vue-rendered rows. Destroy BEFORE data changes, let Vue
   re-render, then create a fresh instance.
   Top Adjusted shows at most 10 rows per page.
──────────────────────────────────────────────────────────── */
let dtTop = null
const SMALL_MENU = [[5, 10], [5, 10]]
const DT_LANGUAGE = { searchPlaceholder: 'Search…' }

function initTopTable() {
  if (!document.getElementById('topAdjustedTable')) return // empty period: nothing to enhance
  dtTop = $('#topAdjustedTable').DataTable({
    dom: '<"inv-dt-toolbar inv-dt-toolbar--right"lf>rtip',
    order: [],
    pageLength: PAGE_SMALL,
    lengthMenu: SMALL_MENU,
    autoWidth: false,
    language: DT_LANGUAGE,
  })

  dtTop.on('length.dt', async (e, settings, len) => {
    currentTopLimit.value = len
    const { from, to } = computeRange()

    dtTop.destroy()
    dtTop = null

    await loadInventoryLogs({ topLimit: len, dateFromVal: from, dateToVal: to })
    await nextTick()
    initTopTable()
  })
}

function destroyAllTables() {
  if (dtTop) { dtTop.destroy(); dtTop = null }
}

async function applyDateFilter() {
  if (isFiltering.value) return
  isFiltering.value = true
  try {
    destroyAllTables()
    const { from, to } = computeRange()
    await loadInventoryLogs({
      topLimit:    currentTopLimit.value,
      dateFromVal: from,
      dateToVal:   to,
    })
    await nextTick()
    initTopTable()
  } finally {
    isFiltering.value = false
  }
}

onMounted(async () => {
  window.addEventListener('keydown', onEscKey)
  window.addEventListener('afterprint', restoreAfterPrint)
  document.addEventListener('pointerdown', onDocPointer)
  window.addEventListener('resize', onResize)
  window.addEventListener('orientationchange', onResize)
  await nextTick()
  updateStickyTop()
  updateStickyHeight()
  topScroller = findScrollParent(rootEl.value)
  ;(topScroller || window).addEventListener('scroll', onTopScroll, { passive: true })
  onTopScroll()
  if (window.ResizeObserver && periodBar.value) {
    barObserver = new ResizeObserver(updateStickyHeight)
    barObserver.observe(periodBar.value)
  }
  const { from, to } = computeRange()
  await loadInventoryLogs({ dateFromVal: from, dateToVal: to })
  await nextTick()

  setTimeout(initTopTable, 200)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onEscKey)
  window.removeEventListener('afterprint', restoreAfterPrint)
  document.removeEventListener('pointerdown', onDocPointer)
  window.removeEventListener('resize', onResize)
  window.removeEventListener('orientationchange', onResize)
  if (barObserver) { barObserver.disconnect(); barObserver = null }
  ;(topScroller || window).removeEventListener('scroll', onTopScroll)
  ;(topScroller || document.body).style.overflow = ''
  clearTimeout(flashTimer)
  destroyAllTables()
})
</script>

<!-- ─── SCOPED: page layout & component styles ────────────
     Breakpoints (same as the Reports page):
       ≥1500px  large screens (roomier gaps)
       ≥1360px  bento: two-column rows
       ≤1100px  tablet landscape (summary cards scroll sideways)
       ≤900px   tablet / phone: tables turn into labelled cards, back-to-top button
       ≤700px   phone: edge-to-edge, export row in header, bottom sheets, 2 × 3 summary cards
       ≤380px   very narrow phones: one field per line in row cards
──────────────────────────────────────────────────────────── -->
<style scoped>
@import url('https://cdn.datatables.net/1.11.5/css/jquery.dataTables.min.css');

.inv-logs {
  --il-bg:             var(--c-bg);
  --il-surface:        var(--c-surface);
  --il-surface-raised: var(--c-surface-raised);
  --il-surface-sunken: var(--c-surface-sunken);
  --il-border:         var(--c-border);
  --il-border-strong:  var(--c-border-strong);
  --il-text-primary:   var(--c-text-primary);
  --il-text-secondary: var(--c-text-secondary);
  --il-text-muted:     var(--c-text-muted);
  --il-text-faint:     var(--c-text-faint);
  --il-accent:         var(--c-accent);
  --il-accent-soft:    var(--c-accent-soft);
  --il-accent-border:  var(--c-accent-border);
  --il-shadow:         var(--c-shadow-sm);
  --il-shadow-lg:      var(--c-shadow-md);

  --il-green:          #10b981;
  --il-green-soft:     rgba(16,185,129,0.12);
  --il-blue:           #3b82f6;
  --il-violet:         #6366f1;
  --il-red:            #f43f5e;
  --il-red-soft:       rgba(244,63,94,0.12);
  --il-amber:          #B45309;

  --il-green-icon:     #D1FAE5;
  --il-blue-icon:      #DBEAFE;
  --il-violet-icon:    #E0E7FF;
  --il-red-icon:       #FFE4E6;
  --il-amber-icon:     #FEF3C7;

  --radius: 20px;
  --il-ease: cubic-bezier(.16, 1, .3, 1);

  /* Height of the pinned period bar (set from script). "Jump to section" uses it. */
  --sticky-h: 0px;

  /* SPACE TUNING: --bleed-x / --bleed-y reclaim part of the app shell's padding
     (same values as Home and Reports). --il-pad-x is the page's own side padding.
     Do NOT add `max-width: 100%` here: it would stop the negative margins from
     stretching the page and leave an empty strip on the right. */
  --bleed-x: 30px;
  --bleed-y: 26px;
  --il-gap: 16px;
  --il-pad-x: 24px;

  min-height: 100%;
  background: var(--il-bg);
  padding: 16px max(var(--il-pad-x), env(safe-area-inset-right)) 40px max(var(--il-pad-x), env(safe-area-inset-left));
  margin: calc(-1 * var(--bleed-y)) calc(-1 * var(--bleed-x)) 0;
  font-family: 'Inter', system-ui, sans-serif;
  display: flex;
  flex-direction: column;
  gap: var(--il-gap);
  transition: background-color 0.22s ease;
  /* `clip` (not `hidden`) stops sideways scroll without breaking the sticky bar. */
  overflow-x: clip;
  -webkit-text-size-adjust: 100%;
}

html[data-theme="dark"] .inv-logs {
  --il-amber:        #FCD34D;
  --il-green-icon:   rgba(16,185,129,0.18);
  --il-blue-icon:    rgba(59,130,246,0.18);
  --il-violet-icon:  rgba(99,102,241,0.18);
  --il-red-icon:     rgba(244,63,94,0.18);
  --il-amber-icon:   rgba(245,158,11,0.16);
  --il-green-soft:   rgba(16,185,129,0.16);
  --il-red-soft:     rgba(244,63,94,0.16);
}

.inv-logs button:focus-visible,
.inv-logs a:focus-visible,
.inv-logs input:focus-visible { outline: 2px solid var(--il-accent); outline-offset: 2px; }

/* Snappier taps on touch screens */
.inv-logs button { touch-action: manipulation; -webkit-tap-highlight-color: transparent; }

/* ── PAGE HEADER ──
   .page-top is display: contents so the header becomes a direct child of .inv-logs. */
.page-top { display: contents; }
.page-header { display: flex; align-items: flex-end; justify-content: space-between; flex-wrap: wrap; gap: 14px; }
.page-heading { min-width: 0; }
.page-title   { font-size: 26px; font-weight: 800; color: var(--il-text-primary); letter-spacing: -.03em; margin: 0; }
.page-sub     { display: flex; align-items: center; flex-wrap: wrap; gap: 6px 8px; margin: 6px 0 0; font-size: 14px; font-weight: 600; color: var(--il-text-secondary); }
.page-updated { display: none; margin: 4px 0 0; font-size: 11.5px; font-weight: 600; color: var(--il-text-muted); }
.chip { font-size: 11.5px; font-weight: 700; padding: 2px 9px; border-radius: 20px; white-space: nowrap; }
.chip--muted { color: var(--il-text-secondary); background: var(--il-surface-raised); border: 1px solid var(--il-border); }
.chip--live  { color: var(--il-green); background: var(--il-green-soft); }

/* ── TOP BLOCK ──
   On screen this wrapper disappears (display: contents) so only the period bar is pinned. */
.top-block { display: contents; }
.sec-anchor { scroll-margin-top: calc(var(--sticky-h, 0px) + 16px); }

/* ── EXPORT BUTTONS ── */
.report-toolbar { display: flex; align-items: center; gap: 8px; flex-wrap: nowrap; }
.report-toolbar--header { display: none; } /* phones only */
.rt-btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 8px;
  height: 36px;
  border: 1px solid var(--il-border-strong);
  background: var(--il-surface-sunken);
  color: var(--il-text-secondary);
  font-family: inherit; font-size: 13px; font-weight: 600; white-space: nowrap;
  padding: 0 15px; border-radius: 10px; cursor: pointer;
  transition: background-color .16s ease, border-color .16s ease, color .16s ease;
}
.rt-btn i { font-size: 12px; }
.rt-btn:hover:not(:disabled) { background: var(--il-surface-raised); border-color: var(--il-accent-border); color: var(--il-text-primary); }
.rt-btn:disabled { opacity: .6; cursor: default; }
.rt-btn--primary { background: var(--il-accent); border-color: var(--il-accent); color: #fff; }
.rt-btn--primary:hover:not(:disabled) { background: #FB923C; border-color: #FB923C; color: #fff; }

/* ── PERIOD BAR (the one pinned element) ── */
.period-bar {
  position: sticky; top: var(--stack-top, 0px); z-index: 30;
  display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
  padding: 10px 12px;
  background: var(--il-surface);
  border: 1px solid var(--il-border);
  border-radius: 14px;
  /* The halo hides rows scrolling underneath instead of letting them peek out. */
  box-shadow: 0 0 0 6px var(--il-bg), var(--il-shadow);
}
.period-nav { display: flex; align-items: center; gap: 6px; }
.period-end { margin-left: auto; display: flex; align-items: center; gap: 14px; }
.period-status { display: flex; align-items: center; }
.period-status-text { font-size: 12px; font-weight: 600; color: var(--il-text-muted); white-space: nowrap; }
.period-status-text--busy { color: var(--il-accent); }

.seg {
  display: inline-flex; gap: 2px; padding: 3px;
  background: var(--il-surface-sunken);
  border: 1px solid var(--il-border);
  border-radius: 11px;
}
.seg-btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 7px;
  border: none; background: transparent; cursor: pointer;
  font-family: inherit; font-size: 12.5px; font-weight: 600;
  color: var(--il-text-muted);
  padding: 7px 14px; border-radius: 8px; white-space: nowrap;
  transition: background-color .16s ease, color .16s ease;
}
.seg-btn:hover:not(.seg-btn--active) { color: var(--il-text-primary); }
.seg-btn--active { background: var(--il-accent); color: #fff; }
.seg--sm .seg-btn { padding: 6px 12px; }
.seg-count {
  font-size: 11px; font-weight: 700; min-width: 20px; padding: 0 6px; text-align: center; border-radius: 10px;
  background: var(--il-surface-raised); color: var(--il-text-muted); font-variant-numeric: tabular-nums;
}
.seg-btn--active .seg-count { background: rgba(255,255,255,.24); color: #fff; }

.icon-btn {
  width: 36px; height: 36px; border-radius: 10px; cursor: pointer; flex-shrink: 0;
  display: inline-flex; align-items: center; justify-content: center;
  border: 1px solid var(--il-border-strong);
  background: var(--il-surface-sunken);
  color: var(--il-text-secondary);
  font-size: 12px;
  transition: background-color .16s ease, border-color .16s ease, color .16s ease;
}
.icon-btn:hover:not(:disabled) { border-color: var(--il-accent-border); color: var(--il-text-primary); background: var(--il-surface-raised); }
.icon-btn:disabled { opacity: .4; cursor: not-allowed; }

.link-btn {
  border: none; background: transparent; cursor: pointer;
  font-family: inherit; font-size: 13px; font-weight: 700;
  color: var(--il-accent); padding: 6px 8px; border-radius: 8px;
}
.link-btn:hover:not(:disabled) { background: var(--il-accent-soft); }
.link-btn:disabled { opacity: .5; cursor: default; }
.link-btn i { margin-right: 6px; font-size: 11px; }

/* ── NOTICE ── */
.notice {
  display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
  padding: 12px 14px; border-radius: 12px;
  font-size: 13px; font-weight: 600; color: var(--il-red);
  background: var(--il-red-soft);
  border: 1px solid rgba(244,63,94,0.28);
}
.notice span { flex: 1; min-width: 200px; }

/* ── CALENDAR PICKER ── */
.picker { position: relative; }
.picker-backdrop, .pk-grab { display: none; }
.picker-trigger {
  display: inline-flex; align-items: center; gap: 10px;
  height: 36px; min-width: 200px; padding: 0 12px 0 13px;
  border: 1.5px solid var(--il-border-strong);
  background: var(--il-surface);
  border-radius: 11px;
  font-family: inherit; font-size: 13.5px; font-weight: 700;
  color: var(--il-text-primary);
  cursor: pointer;
  transition: border-color .15s ease, box-shadow .15s ease, background-color .15s ease;
}
.picker-trigger > span { flex: 1; text-align: left; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
.picker-ico { font-size: 13px; color: var(--il-accent); }
.picker-caret { font-size: 10px; color: var(--il-text-muted); transition: transform .22s var(--il-ease); }
.picker-trigger:hover { border-color: var(--il-accent-border); background: var(--il-surface-raised); }
.picker-trigger--open { border-color: var(--il-accent); box-shadow: 0 0 0 3px var(--il-accent-soft); }
.picker-trigger--open .picker-caret { transform: rotate(180deg); }

.picker-pop {
  position: absolute; top: calc(100% + 6px); left: 0; z-index: 40;
  width: 272px; max-width: calc(100vw - 32px);
  max-height: calc(100vh - 120px); overflow-y: auto; overscroll-behavior: contain;
  padding: 10px;
  background: var(--il-surface);
  border: 1px solid var(--il-border-strong);
  border-radius: 16px;
  box-shadow: 0 24px 48px -18px rgba(0,0,0,.5), 0 4px 14px rgba(0,0,0,.14);
  transform-origin: top left;
  scrollbar-width: thin;
}
.pop-enter-active, .pop-leave-active { transition: opacity .16s ease, transform .2s var(--il-ease); }
.pop-enter-from, .pop-leave-to { opacity: 0; transform: translateY(-6px) scale(.97); }

.pk-span { display: flex; width: 100%; margin-bottom: 8px; }
.pk-span .seg-btn { flex: 1; padding: 5px 6px; font-size: 12px; }

.pk-range { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px; margin-bottom: 6px; }
.pk-range-box {
  min-width: 0; padding: 5px 9px;
  border: 1px solid var(--il-border); border-radius: 9px;
  background: var(--il-surface-sunken);
  transition: border-color .15s ease, box-shadow .15s ease;
}
.pk-range-box span { display: block; font-size: 11px; font-weight: 600; color: var(--il-text-faint); }
.pk-range-box strong { display: block; margin-top: 1px; font-size: 12.5px; font-weight: 700; color: var(--il-text-primary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pk-range-box--active { border-color: var(--il-accent); box-shadow: 0 0 0 3px var(--il-accent-soft); }
.pk-hint { margin: 0 0 8px; font-size: 11.5px; line-height: 1.35; font-weight: 600; color: var(--il-text-muted); }
.pk-limit { font-size: 11px; font-weight: 600; color: var(--il-text-faint); }

.pk-head { display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-bottom: 8px; }
.pk-nav {
  width: 28px; height: 28px; flex-shrink: 0; border-radius: 9px; cursor: pointer;
  display: inline-flex; align-items: center; justify-content: center;
  border: 1px solid transparent; background: var(--il-surface-sunken);
  color: var(--il-text-secondary); font-size: 10.5px;
  transition: background-color .15s ease, color .15s ease, border-color .15s ease;
}
.pk-nav:hover:not(:disabled) { background: var(--il-accent-soft); color: var(--il-accent); border-color: var(--il-accent-border); }
.pk-nav:disabled { opacity: .35; cursor: not-allowed; }
.pk-nav--hide { visibility: hidden; }
.pk-title {
  flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 7px;
  height: 28px; border: none; border-radius: 9px; background: transparent; cursor: pointer;
  font: inherit; font-size: 13.5px; font-weight: 800; letter-spacing: -.01em;
  color: var(--il-text-primary);
  transition: background-color .15s ease;
}
.pk-title i { font-size: 9px; color: var(--il-text-muted); }
.pk-title:hover:not(:disabled) { background: var(--il-surface-raised); }
.pk-title:disabled { cursor: default; }

.pk-days { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 2px; }
.pk-dow { text-align: center; padding: 2px 0 4px; font-size: 11px; font-weight: 600; color: var(--il-text-faint); }
.pk-blank { display: block; }
.pk-day, .pk-cell {
  position: relative; padding: 0;
  border: 1px solid transparent; background: transparent; cursor: pointer;
  font: inherit; font-weight: 600; font-variant-numeric: tabular-nums;
  color: var(--il-text-primary);
  transition: background-color .14s ease, color .14s ease, border-color .14s ease;
}
.pk-day  { height: 31px; min-width: 0; border-radius: 9px;  font-size: 12.5px; }
.pk-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 5px; }
.pk-cell { height: 38px; border-radius: 10px; font-size: 13px; font-weight: 700; }
.pk-day:hover:not(:disabled):not(.pk-on),
.pk-cell:hover:not(:disabled):not(.pk-on) { background: var(--il-accent-soft); color: var(--il-accent); }
.pk-day:disabled, .pk-cell:disabled { opacity: .28; cursor: not-allowed; }
.pk-today { border-color: var(--il-accent-border); color: var(--il-accent); }
.pk-today::after {
  content: ''; position: absolute; bottom: 3px; left: 50%; width: 4px; height: 4px; margin-left: -2px;
  border-radius: 50%; background: var(--il-accent);
}
.pk-on { background: var(--il-accent); border-color: var(--il-accent); color: #fff; box-shadow: 0 6px 14px -6px var(--il-accent); }
.pk-on::after { background: #fff; }
/* Range band: soft fill between the two end days / months / years */
.pk-mid { background: var(--il-accent-soft); border-radius: 6px; color: var(--il-text-primary); }
.pk-edge-s { border-top-right-radius: 4px; border-bottom-right-radius: 4px; }
.pk-edge-e { border-top-left-radius: 4px; border-bottom-left-radius: 4px; }

.pk-foot { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 8px; padding-top: 6px; border-top: 1px solid var(--il-border); }
.pk-link {
  display: inline-flex; align-items: center; gap: 6px; border: none; background: transparent; cursor: pointer;
  font: inherit; font-size: 12px; font-weight: 700; color: var(--il-accent);
  padding: 4px 8px; border-radius: 8px;
  transition: background-color .15s ease;
}
.pk-link i { font-size: 11px; }
.pk-link:hover:not(:disabled) { background: var(--il-accent-soft); }
.pk-link:disabled { opacity: .4; cursor: default; }
.pk-link--muted { color: var(--il-text-muted); }
.pk-link--muted:hover:not(:disabled) { background: var(--il-surface-raised); color: var(--il-text-primary); }

/* ── SECTIONS ── */
.section       { display: flex; flex-direction: column; gap: 12px; min-width: 0; }
.section-title { font-size: 17px; font-weight: 700; color: var(--il-text-primary); margin: 0; letter-spacing: -.01em; }
.card-eyebrow  { font-size: 12px; font-weight: 700; color: var(--il-accent); margin: 0 0 4px; }

/* Content dims and ignores taps while a new period loads */
.bento, .kpi-strip { transition: opacity .2s ease; }
.is-busy { opacity: .55; pointer-events: none; }

/* ── SUMMARY CARDS ──
   Six clickable cards in one row: small icon + label on top, number, action line.
   Narrow screens scroll the row sideways; phones get a 2 × 3 grid. */
.kpi-strip { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 12px; }

.kpi-card {
  appearance: none; -webkit-appearance: none;
  position: relative; overflow: hidden; min-width: 0;
  display: flex; flex-direction: column; gap: 2px;
  font: inherit; text-align: left; cursor: pointer;
  background: var(--il-surface);
  border: 1px solid var(--il-border);
  border-radius: 14px;
  box-shadow: var(--il-shadow);
  padding: 8px 12px 10px;
  transition: box-shadow .18s ease, border-color .18s ease, background-color .22s ease;
}
.kpi-card:hover { box-shadow: var(--il-shadow-lg); border-color: var(--il-accent-border); }
.kpi-card:active { background: var(--il-surface-raised); }
.kpi-card--featured { background: var(--il-accent-soft); border-color: var(--il-accent-border); }
.kpi-card--alert { background: var(--il-red-soft); border-color: rgba(244,63,94,0.25); }

.kpi-head { display: flex; align-items: center; gap: 8px; min-width: 0; }
.kpi-icon-wrap {
  width: 22px; height: 22px; border-radius: 7px; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center; font-size: 10.5px;
}
.kpi-icon-wrap--orange { background: var(--il-accent-soft);  color: var(--il-accent); }
.kpi-icon-wrap--green  { background: var(--il-green-icon);   color: var(--il-green); }
.kpi-icon-wrap--blue   { background: var(--il-blue-icon);    color: var(--il-blue); }
.kpi-icon-wrap--violet { background: var(--il-violet-icon);  color: var(--il-violet); }
.kpi-icon-wrap--red    { background: var(--il-red-icon);     color: var(--il-red); }

.kpi-label {
  font-size: 12px; font-weight: 600; color: var(--il-text-muted); line-height: 1.25;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0;
}
.kpi-value {
  font-size: 19px; font-weight: 800; color: var(--il-text-primary);
  letter-spacing: -.03em; line-height: 1.15; font-variant-numeric: tabular-nums;
  overflow-wrap: anywhere;
}
.kpi-value--green  { color: var(--il-green); }
.kpi-value--violet { color: var(--il-violet); }
.kpi-value--red    { color: var(--il-red); }
.kpi-value--zero   { color: var(--il-text-faint); } /* nothing happened: quiet the number */

.kpi-hint {
  display: flex; align-items: center; gap: 5px;
  font-size: 11.5px; font-weight: 600; color: var(--il-text-muted); line-height: 1.2;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.kpi-hint i { font-size: 9px; transition: transform .18s ease; }
.kpi-card--featured .kpi-hint,
.kpi-card:hover .kpi-hint { color: var(--il-accent); }
.kpi-card:hover .kpi-hint i { transform: translateX(2px); }

.kpi-accent-bar { position: absolute; bottom: 0; left: 0; right: 0; height: 2px; }
.kpi-accent-bar--orange { background: linear-gradient(90deg, var(--il-accent), #FB923C); }
.kpi-accent-bar--green  { background: var(--il-green); }
.kpi-accent-bar--blue   { background: var(--il-blue); }
.kpi-accent-bar--violet { background: var(--il-violet); }
.kpi-accent-bar--red    { background: var(--il-red); }

/* ── SECTION JUMP BAR ── */
.section-nav { display: flex; gap: 8px; flex-wrap: wrap; }
.nav-chip {
  display: inline-flex; align-items: center; gap: 8px;
  height: 34px; padding: 0 12px 0 11px;
  border: 1px solid var(--il-border); border-radius: 20px;
  background: var(--il-surface); color: var(--il-text-secondary);
  font-family: inherit; font-size: 12.5px; font-weight: 600; white-space: nowrap; cursor: pointer;
  transition: background-color .16s ease, border-color .16s ease, color .16s ease;
}
.nav-chip i { font-size: 11px; color: var(--il-accent); }
.nav-chip:hover { background: var(--il-surface-raised); border-color: var(--il-accent-border); color: var(--il-text-primary); }
.nav-chip--active { background: var(--il-accent-soft); border-color: var(--il-accent-border); color: var(--il-accent); }
.nav-count {
  font-size: 11px; font-weight: 700; padding: 1px 7px; border-radius: 10px;
  background: var(--il-surface-sunken); color: var(--il-text-muted); font-variant-numeric: tabular-nums;
}
.nav-chip--active .nav-count { background: var(--il-accent); color: #fff; }

/* ── JUMP HIGHLIGHT ── */
@keyframes il-flash {
  0%   { box-shadow: 0 0 0 3px var(--il-accent-border), var(--il-shadow); }
  100% { box-shadow: 0 0 0 0 transparent, var(--il-shadow); }
}
.card--flash { animation: il-flash 1.4s ease-out; }

/* ── CARDS ── */
.card {
  background: var(--il-surface);
  border-radius: var(--radius);
  border: 1px solid var(--il-border);
  box-shadow: var(--il-shadow);
  padding: 22px 24px 20px;
  min-width: 0;
  transition: background-color .22s ease, border-color .22s ease;
}
.card-header {
  display: flex; align-items: flex-start; justify-content: space-between;
  margin-bottom: 18px; gap: 12px; flex-wrap: wrap;
}
.card-head-main { display: flex; align-items: flex-start; gap: 12px; min-width: 0; flex: 1 1 260px; }
.card-head-end  { display: flex; align-items: center; gap: 8px; flex-shrink: 0; align-self: center; }
.card-title { font-size: 15.5px; font-weight: 700; color: var(--il-text-primary); margin: 0; letter-spacing: -.01em; }
.card-sub   { margin: 3px 0 0; max-width: 620px; font-size: 12.5px; line-height: 1.5; color: var(--il-text-muted); }
.card-ico {
  width: 40px; height: 40px; border-radius: 12px; flex-shrink: 0;
  display: inline-flex; align-items: center; justify-content: center; font-size: 15px;
}
.card-ico--orange { background: var(--il-accent-soft); color: var(--il-accent); }
.card-ico--blue   { background: var(--il-blue-icon);   color: var(--il-blue); }
.card-ico--green  { background: var(--il-green-icon);  color: var(--il-green); }
.card-count {
  white-space: nowrap;
  font-size: 12px; font-weight: 700; padding: 4px 12px; border-radius: 20px;
  background: var(--il-surface-sunken); border: 1px solid var(--il-border); color: var(--il-text-secondary);
}

/* ── EMPTY STATES ── */
.empty-state {
  display: flex; flex-direction: column; align-items: center; gap: 4px;
  padding: 32px 16px; text-align: center; color: var(--il-text-muted);
}
.empty-state i { font-size: 22px; color: var(--il-text-faint); margin-bottom: 6px; }
.empty-state p { margin: 0; font-size: 13.5px; font-weight: 700; color: var(--il-text-secondary); }
.empty-state span { font-size: 12.5px; }

/* ── TABLES ──
   Fixed layout with percentage widths and wrapping text, so every column is
   visible without sideways scrolling. */
.table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }

.data-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 13.5px; font-variant-numeric: tabular-nums; }
.data-table--fixed { table-layout: fixed; }

.data-table tbody td {
  padding: 12px 14px;
  vertical-align: top;
  color: var(--il-text-secondary);
  border-bottom: 1px solid var(--il-border);
  white-space: normal;
  overflow-wrap: anywhere;
  transition: color .22s ease, border-color .22s ease;
}
.data-table tbody tr:hover td { background: var(--il-surface-raised); }
.data-table tbody tr:last-child td { border-bottom: none; }
.data-table tbody td.cell-notes { font-size: 12.5px; line-height: 1.5; }

/* plain (non-DataTables) table needs its own header styling */
.data-table--plain thead th {
  background: var(--il-surface-sunken); color: var(--il-text-muted);
  font-size: 12px; font-weight: 700;
  text-align: left; padding: 11px 14px; border-bottom: 1px solid var(--il-border);
}

.cell-product  { font-weight: 600; color: var(--il-text-primary); font-size: 13.5px; line-height: 1.3; }
.cell-sku      { font-size: 11px; font-weight: 600; letter-spacing: .02em; color: var(--il-text-faint); }
.cell-muted    { color: var(--il-text-secondary); }
.cell-faint    { color: var(--il-text-muted); font-size: 12.5px; }
.cell-positive { color: var(--il-green); font-weight: 700; }
.cell-negative { color: var(--il-red);   font-weight: 700; }
.cell-strong   { font-weight: 800; color: var(--il-text-primary); }
.cell-pct      { display: block; margin-top: 2px; font-size: 11.5px; font-weight: 600; color: var(--il-text-muted); }

.cell-date-day  { font-size: 12.5px; font-weight: 600; color: var(--il-text-secondary); }
.cell-date-time { font-size: 11.5px; color: var(--il-text-muted); margin-top: 2px; }

.cell-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 6px; margin-top: 4px; }
.cell-prod { display: flex; align-items: center; gap: 10px; min-width: 0; }
.cell-prod-text { min-width: 0; }
.avatar {
  width: 34px; height: 34px; border-radius: 10px; flex-shrink: 0;
  display: inline-flex; align-items: center; justify-content: center;
  font-size: 11.5px; font-weight: 800; letter-spacing: .02em;
  color: var(--il-accent); background: var(--il-accent-soft); border: 1px solid var(--il-accent-border);
}

.svc-total td {
  font-weight: 800; color: var(--il-text-primary);
  padding: 12px 14px; border-top: 1px solid var(--il-border-strong);
}
.svc-total td span { font-weight: 600; color: var(--il-text-muted); font-size: 12px; }

/* Row colour bar: stock in / out / other at a glance */
.data-table tbody tr.row--in td:first-child      { box-shadow: inset 3px 0 0 var(--il-green); }
.data-table tbody tr.row--out td:first-child     { box-shadow: inset 3px 0 0 var(--il-red); }
.data-table tbody tr.row--neutral td:first-child { box-shadow: inset 3px 0 0 #F59E0B; }

/* ── PAGER (Extra Services; matches the DataTables pagers) ── */
.svc-pager {
  display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
  padding-top: 12px;
}
.svc-pager-info { font-size: 12.5px; color: var(--il-text-muted); }
.svc-pager-btns { display: flex; align-items: center; gap: 8px; }
.svc-pg-now { font-size: 12.5px; font-weight: 600; color: var(--il-text-secondary); }
.svc-pg-btn {
  border: 1.5px solid var(--il-border-strong); border-radius: 8px;
  background: var(--il-surface); color: var(--il-text-secondary);
  font: inherit; font-size: 12.5px; font-weight: 600; line-height: 1.4;
  padding: 5px 12px; cursor: pointer;
  transition: background-color .15s ease, border-color .15s ease, color .15s ease;
}
.svc-pg-btn:hover:not(:disabled) { background: var(--il-accent-soft); border-color: var(--il-accent-border); color: var(--il-accent); }
.svc-pg-btn:disabled { opacity: .4; cursor: not-allowed; }

/* ── QUANTITY CELL ── */
.qty-main { font-size: 15px; font-weight: 800; letter-spacing: -.02em; line-height: 1.2; color: var(--il-text-primary); }
.qty-main--in      { color: var(--il-green); }
.qty-main--out     { color: var(--il-red); }
.qty-main--neutral { color: var(--il-amber); }
.qty-caption { margin-top: 2px; font-size: 11px; font-weight: 600; color: var(--il-text-faint); }
.qty-chips { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 6px; }
.qty-chip {
  display: inline-flex; align-items: baseline; gap: 5px; padding: 2px 8px; border-radius: 20px;
  font-size: 11px; font-weight: 700; color: var(--il-text-primary); white-space: nowrap;
  background: var(--il-surface-sunken); border: 1px solid var(--il-border);
}
.qty-chip em { font-style: normal; font-weight: 600; color: var(--il-text-muted); }

/* ── PILLS ── */
.unit-pill, .size-pill, .category-pill {
  display: inline-flex; align-items: center; padding: 1px 8px; border-radius: 20px;
  font-size: 10.5px; font-weight: 700; letter-spacing: .02em;
}
.unit-pill { background: #F5F5F4; color: #57534E; }
.size-pill { color: var(--il-text-secondary); background: var(--il-surface-sunken); border: 1px solid var(--il-border); }
.category-pill { color: var(--il-violet); background: #E0E7FF; }
html[data-theme="dark"] .unit-pill { background: rgba(255,255,255,0.08); color: #C4C8D6; }
html[data-theme="dark"] .category-pill { background: rgba(99,102,241,0.18); color: #A5B4FC; }

.pill-stack { display: flex; flex-direction: column; gap: 6px; align-items: flex-start; }
.pill-sub   { display: flex; flex-wrap: wrap; gap: 5px; }
.status-pill {
  display: inline-flex; align-items: center; gap: 5px;
  font-size: 11px; font-weight: 700;
  text-transform: capitalize; letter-spacing: .02em;
  border-radius: 20px; padding: 4px 11px;
  white-space: nowrap;
}
.pill-sub .status-pill { font-size: 10.5px; padding: 3px 9px; }
.status-pill i { font-size: 9.5px; }
.status-pill--in      { background: #D1FAE5; color: #047857; }
.status-pill--out     { background: #FFE4E6; color: #BE123C; }
.status-pill--neutral { background: #FEF3C7; color: #92400E; }
.status-pill--new     { background: #FEF3C7; color: #92400E; text-transform: none; }
.status-pill--cut     { background: #FFEDD5; color: #C2410C; text-transform: none; }
.status-pill--rem     { background: #DBEAFE; color: #1D4ED8; text-transform: none; }
html[data-theme="dark"] .status-pill--in      { background: rgba(16,185,129,0.16); color: #4ADE80; }
html[data-theme="dark"] .status-pill--out     { background: rgba(244,63,94,0.16);  color: #F87171; }
html[data-theme="dark"] .status-pill--neutral { background: rgba(245,158,11,0.16); color: #FCD34D; }
html[data-theme="dark"] .status-pill--new     { background: rgba(245,158,11,0.18); color: #FCD34D; }
html[data-theme="dark"] .status-pill--cut     { background: rgba(251,146,60,0.18); color: #FDBA74; }
html[data-theme="dark"] .status-pill--rem     { background: rgba(59,130,246,0.18); color: #93C5FD; }

/* ── LATEST ACTIVITY TIMELINE ── */
.feed { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 2px; position: relative; }
.feed::before {
  content: ''; position: absolute; left: 7px; top: 18px; bottom: 18px; width: 2px;
  background: var(--il-border); border-radius: 2px;
}
.feed-item {
  position: relative; display: flex; align-items: center; gap: 12px; min-width: 0;
  padding: 9px 8px 9px 32px; border-radius: 10px;
  transition: background-color .16s ease;
}
.feed-item:hover { background: var(--il-surface-raised); }
.feed-item::before {
  content: ''; position: absolute; left: 2px; top: 50%; width: 12px; height: 12px; margin-top: -6px;
  border-radius: 50%; box-sizing: border-box;
  background: var(--il-surface); border: 3px solid var(--il-text-faint);
}
.feed-item--in::before      { border-color: var(--il-green); }
.feed-item--out::before     { border-color: var(--il-red); }
.feed-item--neutral::before { border-color: #F59E0B; }
.feed-main { flex: 1; min-width: 0; }
.feed-name { margin: 0; font-size: 13.5px; font-weight: 600; color: var(--il-text-primary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.feed-meta { margin: 2px 0 0; font-size: 11.5px; color: var(--il-text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.feed-type { text-transform: capitalize; font-weight: 600; color: var(--il-text-secondary); }
.feed-qty  { display: flex; flex-direction: column; align-items: flex-end; gap: 2px; flex-shrink: 0; text-align: right; }
.feed-qty .qty-main { padding: 3px 10px; border-radius: 20px; font-size: 12.5px; background: var(--il-surface-sunken); }
.feed-qty .qty-main--in      { background: var(--il-green-icon); }
.feed-qty .qty-main--out     { background: var(--il-red-icon); }
.feed-qty .qty-main--neutral { background: var(--il-amber-icon); }
.feed-cap { font-size: 10.5px; font-weight: 600; color: var(--il-text-faint); }

/* Day labels inside the timeline + clickable rows */
.feed-day {
  list-style: none; padding: 12px 8px 4px 32px;
  font-size: 12px; font-weight: 700; color: var(--il-text-faint);
}
.feed-day:first-child { padding-top: 0; }
.feed-item { cursor: pointer; }
.feed-item:focus-visible { outline: 2px solid var(--il-accent); outline-offset: -2px; }
.row-link { cursor: pointer; }
.row-link:focus-visible { outline: 2px solid var(--il-accent); outline-offset: -2px; }

/* ── EXTRA SERVICES: totals strip ── */
.svc-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-bottom: 16px; }
.svc-stat {
  padding: 10px 14px; border: 1px solid var(--il-border); border-radius: 12px;
  background: var(--il-surface-raised); min-width: 0;
}
.svc-stat span { display: block; font-size: 12px; font-weight: 600; color: var(--il-text-muted); }
.svc-stat strong { display: block; margin-top: 3px; font-size: 17px; font-weight: 800; letter-spacing: -.02em; color: var(--il-text-primary); overflow-wrap: anywhere; }
.svc-stat--in strong  { color: var(--il-green); }
.svc-stat--out strong { color: var(--il-red); }

/* ── PERIOD SNAPSHOT ── */
.card--snap {
  display: flex; flex-direction: column;
  background: linear-gradient(160deg, var(--il-surface) 0%, var(--il-accent-soft) 160%);
}
.card--snap .card-header { margin-bottom: 14px; }
.snap-net { display: flex; flex-direction: column; gap: 2px; margin-bottom: 12px; }
.snap-net-label { font-size: 12px; font-weight: 600; color: var(--il-text-muted); }
.snap-net-value { font-size: 32px; font-weight: 800; letter-spacing: -.04em; line-height: 1.1; color: var(--il-text-primary); font-variant-numeric: tabular-nums; }
.snap-net-value.is-in  { color: var(--il-green); }
.snap-net-value.is-out { color: var(--il-red); }
.snap-bar {
  display: flex; height: 10px; border-radius: 10px; overflow: hidden;
  background: var(--il-surface-sunken); border: 1px solid var(--il-border);
}
.snap-bar-in  { background: var(--il-green); transition: width .5s var(--il-ease); }
.snap-bar-out { background: var(--il-red);   transition: width .5s var(--il-ease); }
.snap-legend { display: flex; flex-wrap: wrap; gap: 6px 16px; margin: 10px 0 14px; font-size: 12px; font-weight: 600; color: var(--il-text-muted); }
.snap-key { display: inline-flex; align-items: center; gap: 6px; }
.snap-key i { width: 8px; height: 8px; border-radius: 50%; }
.snap-key--in i  { background: var(--il-green); }
.snap-key--out i { background: var(--il-red); }
.snap-key b { color: var(--il-text-primary); font-weight: 800; }
.snap-list { list-style: none; margin: auto 0 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.snap-list li {
  display: flex; align-items: center; justify-content: space-between; gap: 12px;
  padding: 8px 12px; border-radius: 10px;
  background: var(--il-surface-raised); border: 1px solid var(--il-border);
  font-size: 12.5px; color: var(--il-text-secondary);
}
.snap-list strong { font-weight: 800; color: var(--il-text-primary); text-align: right; }
.snap-top { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0; }

/* ── MODALS ── */
.il-modal-backdrop {
  position: fixed; inset: 0; z-index: 1000;
  background: rgba(8,10,16,.55);
  display: flex; align-items: center; justify-content: center; padding: 20px;
}
.il-modal-backdrop--top { z-index: 1010; } /* breakdown opens above the history modal */
.il-modal {
  width: min(640px, 100%);
  max-height: min(80vh, 640px);
  display: flex; flex-direction: column; gap: 14px;
  background: var(--il-surface);
  border: 1px solid var(--il-border);
  border-radius: var(--radius);
  box-shadow: var(--il-shadow-lg);
  padding: 22px 24px 18px;
}
.il-modal--wide { width: min(1040px, 100%); height: min(88vh, 780px); max-height: none; }
.il-modal-grab { display: none; }
.il-modal-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
.il-modal-title { margin: 0; font-size: 17px; font-weight: 700; color: var(--il-text-primary); letter-spacing: -.01em; }
.il-modal-sub { margin: 3px 0 0; font-size: 12.5px; font-weight: 600; color: var(--il-text-muted); }
.il-modal-close {
  border: 1px solid var(--il-border-strong);
  background: var(--il-surface-sunken);
  color: var(--il-text-secondary);
  width: 32px; height: 32px; border-radius: 9px; cursor: pointer; flex-shrink: 0;
}
.il-modal-close:hover { color: var(--il-text-primary); border-color: var(--il-accent-border); }
.il-modal-body { overflow-y: auto; min-height: 0; -webkit-overflow-scrolling: touch; overscroll-behavior: contain; }
.hist-body { flex: 1; padding-right: 2px; }

.il-unit-chips { display: flex; flex-wrap: wrap; gap: 8px; }
.il-unit-chip { font-size: 12.5px; font-weight: 700; border-radius: 20px; padding: 4px 12px; }
.il-unit-chip--in  { background: var(--il-green-icon); color: var(--il-green); }
.il-unit-chip--out { background: var(--il-red-icon);   color: var(--il-red); }

.il-break-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.il-break-table th {
  text-align: left; padding: 8px 12px;
  font-size: 12px; font-weight: 700; color: var(--il-text-muted);
  border-bottom: 1px solid var(--il-border);
  position: sticky; top: 0; background: var(--il-surface);
}
.il-break-table td { padding: 10px 12px; border-bottom: 1px solid var(--il-border); }
.il-break-table tbody tr:last-child td { border-bottom: none; }
.il-break-table .il-prod-row--has-sizes td { border-bottom: none; padding-bottom: 4px; }
.il-var-row td { padding: 6px 12px 6px 28px; font-size: 13px; background: var(--il-surface-sunken); border-bottom: 1px solid var(--il-border); }
.il-var-name { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; font-weight: 600; color: var(--il-text-secondary); }
.il-var-dot { width: 6px; height: 6px; border-radius: 50%; background: var(--il-accent); flex-shrink: 0; }
.il-var-price { font-size: 11px; font-weight: 700; padding: 1px 8px; border-radius: 20px; background: var(--il-accent-soft); color: var(--il-accent); }
.il-var-note { margin: 2px 0 0 14px; font-size: 11px; color: var(--il-text-faint); }
.il-var-note i { font-size: 9.5px; margin-right: 3px; }

.hist-tools { display: flex; align-items: center; gap: 10px 14px; flex-wrap: wrap; }
.hist-search {
  display: flex; align-items: center; gap: 8px; flex: 1; min-width: 200px; max-width: 360px;
  height: 36px; padding: 0 11px; margin-left: auto;
  border: 1.5px solid var(--il-border-strong); border-radius: 10px; background: var(--il-surface);
  transition: border-color .15s ease, box-shadow .15s ease;
}
.hist-search i { font-size: 12px; color: var(--il-text-muted); }
.hist-clear {
  width: 24px; height: 24px; flex-shrink: 0; border: none; border-radius: 50%; cursor: pointer;
  display: inline-flex; align-items: center; justify-content: center;
  background: var(--il-surface-sunken); color: var(--il-text-muted);
}
.hist-clear:hover { background: var(--il-accent-soft); color: var(--il-accent); }
.hist-clear i { font-size: 11px; }
.hist-sort { display: inline-flex; align-items: center; gap: 8px; font-size: 12.5px; font-weight: 600; color: var(--il-text-muted); }
.hist-sort select {
  height: 36px; padding: 0 28px 0 10px; border: 1.5px solid var(--il-border-strong); border-radius: 10px;
  background: var(--il-surface); color: var(--il-text-primary); font: inherit; font-size: 13px; cursor: pointer;
}
.hist-sort select:focus-visible { outline: none; border-color: var(--il-accent); box-shadow: 0 0 0 3px var(--il-accent-soft); }
.seg-btn--zero { opacity: .55; }
.hist-search input {
  flex: 1; min-width: 0; border: none; outline: none; background: transparent;
  font: inherit; font-size: 13px; color: var(--il-text-primary);
}
.hist-search:focus-within { border-color: var(--il-accent); box-shadow: 0 0 0 3px var(--il-accent-soft); }
/* The box already shows the focus ring, so the input itself gets none (it was drawing a second square outline inside). */
.inv-logs .hist-search input:focus,
.inv-logs .hist-search input:focus-visible { outline: none; box-shadow: none; }
.hist-table { width: 100%; table-layout: fixed; }
.hist-table thead th {
  position: sticky; top: 0; z-index: 2;
  background: var(--il-surface-sunken); color: var(--il-text-muted);
  font-size: 12px; font-weight: 700;
  text-align: left; padding: 10px 14px; border-bottom: 1px solid var(--il-border);
}
.hist-more {
  display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
  padding: 12px 2px 4px; font-size: 12.5px; color: var(--il-text-muted);
}

/* ── BACK TO TOP: floating arrow, phones and tablets only ── */
.back-top { display: none; }

/* Print-only blocks are hidden on screen */
.print-only { display: none; }

/* ══════════════ BENTO GRID ══════════════ */
.bento {
  display: grid; grid-template-columns: repeat(12, minmax(0, 1fr));
  gap: var(--il-gap); align-items: stretch; min-width: 0;
}
.bento > .section { grid-column: 1 / -1; min-width: 0; }
.bento > .section > .card { flex: 1; }

/* One column on small screens: reading order set with `order` */
.bento > #sec-top      { order: 1; }
.bento > #sec-snapshot { order: 2; }
.bento > #sec-latest   { order: 3; }
.bento > #sec-services { order: 4; }
.bento > #sec-logs     { order: 5; }

@media screen and (min-width: 701px) and (max-width: 1359px) {
  .bento > #sec-snapshot,
  .bento > #sec-latest { grid-column: span 6; }
}
@media screen and (min-width: 1360px) {
  .bento > #sec-top      { grid-column: 1 / span 8;  grid-row: 1; }
  .bento > #sec-snapshot { grid-column: 9 / span 4;  grid-row: 1; }
  .bento > #sec-latest   { grid-column: 1 / span 4;  grid-row: 2; }
  .bento > #sec-services { grid-column: 5 / span 8;  grid-row: 2; }
  .bento > #sec-logs     { grid-column: 1 / -1;      grid-row: 3; }
}

/* ══════════════ RESPONSIVE (screen only, so paper never collapses into cards) ══════════════ */

/* Desktop / tablet: each row is its own soft rounded strip instead of ruled lines */
@media screen and (min-width: 901px) {
  .data-table { border-spacing: 0 5px; }
  .data-table tbody td {
    background: var(--il-surface-raised);
    border-bottom: none;
    padding: 11px 14px;
    vertical-align: middle;
  }
  .data-table tbody td:first-child { border-radius: 14px 0 0 14px; }
  .data-table tbody td:last-child  { border-radius: 0 14px 14px 0; }
  .data-table tbody tr:hover td { background: var(--il-accent-soft); }

  .data-table--plain thead th { border-bottom: none; padding: 10px 14px; }
  .data-table--plain thead th:first-child { border-radius: 10px 0 0 10px; }
  .data-table--plain thead th:last-child  { border-radius: 0 10px 10px 0; }

  .svc-total td { background: var(--il-accent-soft); border-top: none; padding: 12px 14px; }
  .svc-total td:first-child { border-radius: 14px 0 0 14px; }
  .svc-total td:last-child  { border-radius: 0 14px 14px 0; }

  /* Column widths tuned to the bento tiles (override the inline widths) */
  #topAdjustedTable thead th:nth-child(1) { width: 37% !important; }
  #topAdjustedTable thead th:nth-child(2) { width: 15% !important; }
  #topAdjustedTable thead th:nth-child(3),
  #topAdjustedTable thead th:nth-child(4),
  #topAdjustedTable thead th:nth-child(5) { width: 16% !important; }
}

/* Large screens: more breathing room */
@media screen and (min-width: 1500px) {
  .inv-logs { --il-gap: 20px; --il-pad-x: 32px; padding-bottom: 48px; }
  .card { padding: 24px 28px 22px; }
}

/* Tablet landscape: the six cards scroll sideways in one short row */
@media screen and (max-width: 1100px) {
  .inv-logs { --bleed-x: 22px; --bleed-y: 20px; }
  .kpi-strip {
    display: flex; overflow-x: auto; padding-bottom: 2px; scrollbar-width: thin;
    scroll-snap-type: x proximity; -webkit-overflow-scrolling: touch;
  }
  .kpi-card { flex: 0 0 170px; scroll-snap-align: start; }
}

/* Tablet portrait + phones */
@media screen and (max-width: 900px) {
  .inv-logs { --il-pad-x: 16px; --il-gap: 14px; padding-top: 12px; padding-bottom: 32px; }
  .period-bar { gap: 10px; }
  .period-end { margin-left: 0; width: 100%; justify-content: space-between; }
  .picker-trigger { min-width: 180px; }

  .back-top {
    position: fixed; z-index: 45;
    --back-top-bottom: 104px;
    right: max(16px, env(safe-area-inset-right));
    bottom: calc(var(--back-top-bottom) + env(safe-area-inset-bottom, 0px));
    width: 42px; height: 42px; border-radius: 50%;
    display: inline-flex; align-items: center; justify-content: center;
    border: 1.5px solid #CBD5E1;
    background: var(--il-surface);
    color: #475569;
    font-size: 13px; cursor: pointer;
    box-shadow: 0 6px 18px rgba(15, 23, 42, 0.18);
    opacity: 0; transform: translateY(14px) scale(.9); pointer-events: none; visibility: hidden;
    transition: opacity .2s ease, transform .22s var(--il-ease), visibility 0s linear .22s;
  }
  html[data-theme="dark"] .back-top { border-color: #334155; color: #CBD5E1; }
  .back-top--on {
    opacity: 1; transform: none; pointer-events: auto; visibility: visible;
    transition: opacity .2s ease, transform .22s var(--il-ease), visibility 0s;
  }
  .back-top:active { transform: scale(.94); }

  .feed { gap: 0; }

  /* Each table row becomes a labelled card. Product / Quantity / Notes / Service
     take the full width; the short fields sit two per line. */
  .data-table--stack,
  .data-table--stack tbody,
  .data-table--stack tfoot { display: block; width: 100%; }
  .data-table--stack { table-layout: auto; }
  .data-table--stack thead { display: none; }

  .data-table--stack tbody tr {
    display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 8px;
    width: 100%;
    border: 1px solid var(--il-border); border-radius: 12px;
    padding: 6px 4px; margin-bottom: 12px;
    background: var(--il-surface);
  }
  .data-table--stack tbody td {
    display: block; width: auto; min-width: 0;
    border-bottom: none; padding: 8px 12px;
  }
  .data-table--stack tbody td[data-label]::before {
    content: attr(data-label);
    display: block; margin-bottom: 4px;
    font-size: 12px; font-weight: 600; color: var(--il-text-faint);
  }
  .data-table--stack tbody td[data-label="Product"],
  .data-table--stack tbody td[data-label="Quantity"],
  .data-table--stack tbody td[data-label="Notes"],
  .data-table--stack tbody td[data-label="Service"],
  .data-table--stack tbody td[colspan] { grid-column: 1 / -1; }
  /* The product is the card's title: no label, a divider underneath */
  .data-table--stack tbody td[data-label="Product"]::before,
  .data-table--stack tbody td[data-label="Service"]::before { display: none; }
  .data-table--stack tbody td[data-label="Product"],
  .data-table--stack tbody td[data-label="Service"] {
    padding-bottom: 10px; margin-bottom: 4px; border-bottom: 1px solid var(--il-border);
  }
  .data-table--stack tbody td.cell-notes:empty { display: none; }
  .data-table--stack tbody tr:hover td { background: transparent; }

  .data-table--stack tfoot tr { display: flex; flex-wrap: wrap; gap: 6px 14px; padding: 10px 12px; width: 100%; }
  .data-table--stack tfoot td { display: block; width: auto; padding: 0; }
  .data-table--stack tfoot td:empty { display: none; }

  /* The colour bar moves from the first cell to the card's left edge */
  .data-table--stack tbody tr.row--in td:first-child,
  .data-table--stack tbody tr.row--out td:first-child,
  .data-table--stack tbody tr.row--neutral td:first-child { box-shadow: none; }
  .data-table--stack tbody tr.row--in      { border-left: 4px solid var(--il-green); }
  .data-table--stack tbody tr.row--out     { border-left: 4px solid var(--il-red); }
  .data-table--stack tbody tr.row--neutral { border-left: 4px solid #F59E0B; }
}

/* Phone: edge-to-edge, big touch targets, bottom sheets, single-column cards */
@media screen and (max-width: 700px) {
  .inv-logs {
    --bleed-x: 16px; --bleed-y: 16px; --il-pad-x: 12px; --il-gap: 12px;
    padding-top: 10px;
    padding-bottom: calc(32px + env(safe-area-inset-bottom, 0px));
  }

  .page-header { flex-direction: column; align-items: stretch; gap: 12px; }
  .page-title { font-size: 23px; }
  .page-updated { display: block; }
  .report-toolbar--header { display: flex; width: 100%; }
  .report-toolbar--header .rt-btn { flex: 1; height: 44px; padding: 0 8px; }

  /* Pinned bar: group-by + navigation only */
  .period-bar { flex-direction: column; align-items: stretch; gap: 8px; padding: 8px 10px; }
  .seg { width: 100%; }
  .seg-btn { flex: 1; padding: 9px 6px; font-size: 13px; }
  .period-nav { width: 100%; gap: 8px; }
  .icon-btn { width: 44px; height: 44px; border-radius: 11px; font-size: 13px; }
  .picker { flex: 1; min-width: 0; }
  .picker-trigger { width: 100%; min-width: 0; height: 44px; font-size: 14px; }
  .link-btn--current {
    align-self: stretch; text-align: center; padding: 10px; font-size: 13px;
    background: var(--il-accent-soft); border: 1px solid var(--il-accent-border);
  }
  .period-end { display: none; }

  /* Calendar picker becomes a bottom sheet with a dimmed backdrop */
  .picker-backdrop { display: block; position: fixed; inset: 0; z-index: 50; background: rgba(8, 10, 16, .5); }
  .picker-pop {
    position: fixed; left: 0; right: 0; bottom: 0; top: auto; z-index: 60;
    width: auto; max-width: none; max-height: 82vh; overflow-y: auto;
    padding: 8px 14px calc(12px + env(safe-area-inset-bottom, 0px));
    border-radius: 20px 20px 0 0; border-bottom: none;
    box-shadow: 0 -18px 50px -12px rgba(0,0,0,.45);
    transform-origin: bottom center;
  }
  .pop-enter-from, .pop-leave-to { opacity: 0; transform: translateY(32px); }
  .pk-grab { display: block; width: 36px; height: 4px; margin: 0 auto 8px; border-radius: 4px; background: var(--il-border-strong); }
  .pk-span .seg-btn { padding: 8px 6px; font-size: 13px; }
  .pk-nav { width: 34px; height: 34px; font-size: 11.5px; }
  .pk-title { height: 34px; font-size: 14.5px; }
  .pk-days { gap: 3px; }
  .pk-day { height: 38px; font-size: 13.5px; }
  .pk-cell { height: 44px; font-size: 14px; }
  .pk-link { padding: 8px 10px; font-size: 13px; }
  .pk-range-box strong { font-size: 13px; }

  /* Summary cards: a 2 × 3 grid (nothing hidden off-screen) */
  .kpi-strip { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; overflow: visible; padding-bottom: 0; }
  .kpi-card { flex: none; padding: 8px 10px 10px; }
  .kpi-value { font-size: 18px; }

  /* Jump bar scrolls sideways */
  .section-nav { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; -webkit-overflow-scrolling: touch; padding-bottom: 2px; }
  .section-nav::-webkit-scrollbar { display: none; }
  .nav-chip { flex-shrink: 0; height: 38px; font-size: 13px; }

  /* Cards */
  .card { padding: 18px 14px 16px; border-radius: 16px; }
  .card-header { margin-bottom: 14px; }
  .card-sub { font-size: 12px; }
  .card-head-main { flex-basis: 100%; }
  .card-head-end { width: 100%; justify-content: space-between; align-self: stretch; }
  .feed-item { padding: 10px 8px 10px 30px; }
  .svc-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .svc-stat:first-child { grid-column: 1 / -1; }
  .svc-stat strong { font-size: 16px; }

  /* Extra Services pager: big, full-width buttons */
  .svc-pager { flex-direction: column; align-items: stretch; gap: 10px; }
  .svc-pager-info { text-align: center; }
  .svc-pager-btns { justify-content: space-between; }
  .svc-pg-btn { min-height: 40px; padding: 0 16px; font-size: 13px; }

  /* Modals become bottom sheets */
  .il-modal-backdrop { align-items: flex-end; padding: 0; }
  .il-modal {
    width: 100%; max-height: 88vh;
    border-radius: 22px 22px 0 0; border-bottom: none;
    padding: 10px 16px calc(16px + env(safe-area-inset-bottom, 0px));
  }
  .il-modal--wide { height: 88vh; }
  .il-modal-grab { display: block; width: 38px; height: 4px; margin: 0 auto 2px; border-radius: 4px; background: var(--il-border-strong); }
  .il-modal-close { width: 38px; height: 38px; }
  .il-break-table { font-size: 13px; }
  .il-break-table th, .il-break-table td { padding: 9px 8px; }
  .il-var-row td { padding-left: 16px; }

  .hist-search { max-width: none; margin-left: 0; flex-basis: 100%; height: 42px; }
  .hist-sort { flex: 1; }
  .hist-sort select { flex: 1; height: 42px; }
  .hist-tools .seg { width: 100%; overflow-x: auto; scrollbar-width: none; }
  .hist-tools .seg-btn { flex: 1 0 auto; padding: 9px 10px; }
  .hist-more { flex-direction: column; align-items: stretch; text-align: center; }
  .hist-more .svc-pg-btn { min-height: 40px; }
}

@media screen and (max-width: 480px) {
  .kpi-value { font-size: 17px; }
}

/* Very narrow phones: one field per line inside the row cards */
@media screen and (max-width: 380px) {
  .inv-logs { --il-pad-x: 10px; }
  .data-table--stack tbody tr { grid-template-columns: minmax(0, 1fr); }
  .kpi-strip { gap: 8px; }
  .kpi-card { padding: 8px 9px 10px; }
  .seg-btn { font-size: 12.5px; }
  .picker-trigger { font-size: 13px; }
}

/* Landscape phones: keep the pinned bar short so content still fits */
@media screen and (max-height: 520px) and (orientation: landscape) and (max-width: 1000px) {
  .period-bar { padding: 6px 10px; }
  .picker-pop { max-height: 92vh; }
}

@media (prefers-reduced-motion: reduce) {
  .inv-logs * { transition: none !important; }
  .card--flash { animation: none; }
}

/* ════════════════ PRINT MODE (scoped) ════════════════
   The report always prints on white, whatever theme the app is in:
   the colour tokens are reset to light values first.            */
@media print {

  .inv-logs,
  html[data-theme="dark"] .inv-logs {
    --il-bg: #ffffff;
    --il-surface: #ffffff;
    --il-surface-raised: #f8fafc;
    --il-surface-sunken: #f8fafc;
    --il-border: #e2e8f0;
    --il-border-strong: #cbd5e1;
    --il-text-primary: #0f172a;
    --il-text-secondary: #334155;
    --il-text-muted: #64748b;
    --il-text-faint: #94a3b8;
    --il-accent: #EA580C;
    --il-accent-soft: #FFF1E8;
    --il-accent-border: #FDBA74;
    --il-amber: #B45309;
    --il-green-icon: #D1FAE5;
    --il-blue-icon: #DBEAFE;
    --il-violet-icon: #E0E7FF;
    --il-red-icon: #FFE4E6;

    background: #ffffff !important;
    padding: 0 !important;
    margin: 0 !important;
    gap: 16px !important;
    counter-reset: ps;
    font-family: 'Inter', Arial, sans-serif !important;
    font-size: 10.5px;
    color: #0f172a;
  }

  .inv-logs,
  .inv-logs * {
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }

  /* Hide everything interactive. The letterhead replaces the screen header. */
  .page-top,
  .period-bar,
  .notice,
  .svc-pager,
  .section--screen,
  .card-eyebrow,
  .back-top,
  .section-nav,
  .svc-stats,
  .card-ico,
  .card-count,
  .card-head-end,
  .empty-state i,
  .il-modal-backdrop { display: none !important; }

  .print-logs { display: flex !important; }

  /* The bento grid is just a plain column on paper */
  .bento { display: flex !important; flex-direction: column; gap: 16px; opacity: 1 !important; }
  .bento > .section { order: 0 !important; }
  .avatar { display: none !important; }

  /* The top block holds only the summary tiles on paper */
  .top-block { display: block !important; }

  /* ── Letterhead ── */
  .print-header { display: block !important; margin-bottom: 4px; }
  .print-header p, .print-header h1, .print-header dl, .print-header dd { margin: 0; }
  .ph-band { height: 6px; border-radius: 3px; background: linear-gradient(90deg, #0f172a 0%, #0f172a 55%, #EA580C 55%, #F59E0B 100%); }
  .ph-row { display: flex !important; justify-content: space-between; align-items: center; gap: 24px; padding: 14px 0; }
  .ph-brand { display: flex; align-items: center; gap: 12px; }
  .ph-logo {
    display: inline-flex; align-items: center; justify-content: center;
    width: 40px; height: 40px; border-radius: 9px;
    font-size: 15px; font-weight: 800; letter-spacing: .02em;
    color: #fff; background: #EA580C;
  }
  .ph-name { font-size: 16px; font-weight: 800; letter-spacing: -.02em; color: #0f172a; line-height: 1.15; }
  .ph-tag  { margin-top: 3px !important; font-size: 9.5px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: #64748b; }
  .ph-meta { display: grid; grid-template-columns: auto auto; column-gap: 20px; row-gap: 3px; padding: 8px 14px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; }
  .ph-meta > div { display: contents; }
  .ph-meta dt { font-size: 8px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #94a3b8; align-self: center; }
  .ph-meta dd { font-size: 10px; font-weight: 600; color: #0f172a; text-align: right; white-space: nowrap; }

  .ph-title-row {
    display: flex !important; align-items: center; justify-content: space-between; gap: 16px;
    padding: 14px 18px; border-radius: 8px; border-left: 5px solid #EA580C;
    background: #0f172a; color: #fff;
  }
  .ph-kicker { font-size: 8.5px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #fdba74; }
  .ph-title  { margin-top: 3px !important; font-size: 21px; font-weight: 800; letter-spacing: -.02em; color: #fff; line-height: 1.15; }
  .ph-title-right { text-align: right; }
  .ph-period { font-size: 14px; font-weight: 700; color: #fff; }
  .ph-chip {
    display: inline-block; margin-top: 5px; padding: 2px 9px; border-radius: 10px;
    font-size: 8.5px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase;
  }
  .ph-chip--live   { color: #064e3b; background: #6ee7b7; }
  .ph-chip--closed { color: #334155; background: #e2e8f0; }
  .ph-lead {
    margin-top: 14px !important; padding: 10px 14px;
    border-left: 3px solid #EA580C; border-radius: 0 6px 6px 0; background: #f8fafc;
    font-size: 10.5px; line-height: 1.6; color: #334155;
  }

  /* ── Numbered section headings (01, 02, …): the report really is a sequence ── */
  .section { gap: 10px !important; margin-bottom: 2px !important; }
  .section-title,
  .card-title {
    display: flex !important; align-items: center; gap: 9px;
    counter-increment: ps;
    margin: 0 0 10px !important; padding-bottom: 7px;
    font-size: 13px !important; font-weight: 800; letter-spacing: -.01em;
    color: #0f172a !important; border-bottom: 1.5px solid #0f172a;
    break-after: avoid; page-break-after: avoid;
  }
  .section-title::before,
  .card-title::before {
    content: counter(ps, decimal-leading-zero);
    display: inline-flex; align-items: center; justify-content: center;
    min-width: 22px; height: 20px; padding: 0 5px; border-radius: 5px;
    font-size: 9px; font-weight: 800; letter-spacing: .04em; color: #fff; background: #EA580C;
  }
  .card-sub { margin: -4px 0 10px !important; max-width: none !important; color: #64748b !important; font-size: 9.5px !important; }

  /* ── Summary tiles: all six on one row ── */
  .kpi-strip { display: grid !important; grid-template-columns: repeat(6, minmax(0, 1fr)) !important; gap: 6px !important; overflow: visible !important; opacity: 1 !important; }
  .kpi-card {
    flex: none !important; gap: 4px !important;
    background: #ffffff !important; border: 1px solid #e2e8f0 !important; border-left: 3px solid #EA580C !important;
    box-shadow: none !important; border-radius: 6px !important;
    padding: 8px 8px 7px !important; break-inside: avoid; page-break-inside: avoid;
  }
  .kpi-card--featured { background: #FFF1E8 !important; border-color: #FED7AA !important; border-left-color: #EA580C !important; }
  .kpi-card--alert { background: #FFF1F2 !important; border-color: #FECDD3 !important; border-left-color: #e11d48 !important; }
  .kpi-head { gap: 5px !important; }
  .kpi-icon-wrap { width: 18px !important; height: 18px !important; border-radius: 5px !important; font-size: 8px !important; }
  .kpi-icon-wrap--orange { background: #FFEDD5 !important; color: #EA580C !important; }
  .kpi-icon-wrap--green  { background: #D1FAE5 !important; color: #059669 !important; }
  .kpi-icon-wrap--blue   { background: #DBEAFE !important; color: #2563EB !important; }
  .kpi-icon-wrap--violet { background: #E0E7FF !important; color: #6366F1 !important; }
  .kpi-icon-wrap--red    { background: #FFE4E6 !important; color: #e11d48 !important; }
  .kpi-label { color: #64748b !important; font-size: 7px !important; font-weight: 800 !important; }
  .kpi-value { color: #0f172a !important; font-size: 12.5px !important; }
  .kpi-value--green  { color: #047857 !important; }
  .kpi-value--violet { color: #6366F1 !important; }
  .kpi-value--red    { color: #be123c !important; }
  .kpi-accent-bar, .kpi-hint { display: none !important; }

  /* ── Cards become flat sections ── */
  .card {
    background: #ffffff !important; border: none !important;
    box-shadow: none !important; border-radius: 0 !important;
    padding: 0 !important; animation: none !important;
  }
  .card-header { display: block !important; margin-bottom: 0 !important; }
  .card-head-main { display: block !important; }
  .table-wrap { overflow: visible !important; }

  /* ── Table cell content ── */
  .data-table { font-size: 10px !important; }
  .cell-product  { color: #0f172a !important; font-size: 10.5px !important; }
  .cell-sku      { color: #94a3b8 !important; font-size: 8.5px !important; }
  .cell-faint    { color: #94a3b8 !important; font-size: 9.5px !important; }
  .cell-date-day  { color: #334155 !important; font-size: 9.5px !important; }
  .cell-date-time { color: #94a3b8 !important; font-size: 8.5px !important; }
  .cell-notes { font-size: 9.5px !important; }
  .cell-strong { color: #0f172a !important; }
  .cell-meta { gap: 4px !important; margin-top: 3px !important; }

  .qty-main { font-size: 11.5px !important; }
  .qty-main--in      { color: #047857 !important; }
  .qty-main--out     { color: #be123c !important; }
  .qty-main--neutral { color: #B45309 !important; }
  .qty-caption { color: #94a3b8 !important; font-size: 8.5px !important; }
  .qty-chip { font-size: 8.5px !important; padding: 1px 6px !important; background: #f8fafc !important; border-color: #e2e8f0 !important; color: #0f172a !important; }
  .qty-chip em { color: #64748b !important; }

  .status-pill { font-size: 8.5px !important; padding: 2px 8px !important; }
  .pill-sub .status-pill { font-size: 8px !important; }
  .status-pill--in      { background: #D1FAE5 !important; color: #047857 !important; }
  .status-pill--out     { background: #FFE4E6 !important; color: #BE123C !important; }
  .status-pill--neutral { background: #FEF3C7 !important; color: #92400E !important; }
  .status-pill--new { background: #FEF3C7 !important; color: #92400E !important; }
  .status-pill--cut { background: #FFEDD5 !important; color: #C2410C !important; }
  .status-pill--rem { background: #DBEAFE !important; color: #1D4ED8 !important; }

  .unit-pill { font-size: 8px !important; padding: 1px 6px !important; background: #F1F5F9 !important; color: #475569 !important; }
  .size-pill { font-size: 8px !important; padding: 1px 6px !important; background: #F1F5F9 !important; border-color: #e2e8f0 !important; color: #475569 !important; }
  .category-pill { font-size: 8.5px !important; padding: 2px 8px !important; background: #E0E7FF !important; color: #4F46E5 !important; }

  /* ── Notes, sign-off, end of report ── */
  .print-notes { display: block !important; margin-top: 8px; break-inside: avoid; page-break-inside: avoid; }
  .pn-title {
    margin: 0 0 8px !important; padding-bottom: 6px;
    font-size: 11px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase;
    color: #0f172a; border-bottom: 1.5px solid #0f172a;
  }
  .print-notes ul { margin: 0; padding: 0 0 0 16px; list-style: disc; font-size: 9.5px; line-height: 1.6; color: #475569; }
  .print-notes li { margin-bottom: 2px; }
  .print-notes b { color: #0f172a; }
  .pn-sign { display: grid; grid-template-columns: 1.3fr 1.3fr .8fr; gap: 28px; margin-top: 30px; }
  .pn-sign span { display: block; height: 22px; border-bottom: 1px solid #0f172a; }
  .pn-sign p { margin: 4px 0 0 !important; font-size: 8.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #64748b; }

  .print-end {
    display: flex !important; justify-content: space-between; gap: 12px;
    margin-top: 6px; padding-top: 8px;
    font-size: 8.5px; color: #94a3b8; border-top: 2px solid #0f172a;
  }
}
</style>

<!-- Global (unscoped) DataTables overrides, namespaced under .inv-logs -->
<style>
.inv-logs table.dataTable thead th.sorting,
.inv-logs table.dataTable thead th.sorting_asc,
.inv-logs table.dataTable thead th.sorting_desc,
.inv-logs table.dataTable thead th.sorting_asc_disabled,
.inv-logs table.dataTable thead th.sorting_desc_disabled {
  background-image: none !important;
  background-size: 0 !important;
  cursor: pointer;
  position: relative;
  padding-right: 28px !important;
}

.inv-logs table.dataTable thead th.sorting::after,
.inv-logs table.dataTable thead th.sorting_asc::after,
.inv-logs table.dataTable thead th.sorting_desc::after {
  font-family: 'Font Awesome 6 Free', 'FontAwesome', sans-serif;
  font-weight: 900; font-size: 9px;
  position: absolute; right: 10px; top: 50%;
  transform: translateY(-50%); line-height: 1;
  content: '\f0dc'; color: #D6CFC8;
}
.inv-logs table.dataTable thead th.sorting_asc::after  { content: '\f0de'; color: #EA580C; }
.inv-logs table.dataTable thead th.sorting_desc::after { content: '\f0dd'; color: #EA580C; }

html[data-theme="dark"] .inv-logs table.dataTable thead th.sorting::after       { color: #555B72; }
html[data-theme="dark"] .inv-logs table.dataTable thead th.sorting_asc::after,
html[data-theme="dark"] .inv-logs table.dataTable thead th.sorting_desc::after  { color: #FB923C; }

.inv-logs table.dataTable thead th {
  background: #FAFAF9 !important; color: #78716C !important;
  font-size: 12px !important; font-weight: 700 !important;
  text-align: left !important; padding: 10px 14px !important;
  border-bottom: 1px solid #F5F0EB !important;
  white-space: normal; border-top: none !important;
}
.inv-logs table.dataTable thead th:first-child { border-radius: 10px 0 0 10px; }
.inv-logs table.dataTable thead th:last-child  { border-radius: 0 10px 10px 0; }

html[data-theme="dark"] .inv-logs table.dataTable thead th {
  background: #222535 !important; color: #8B90A8 !important;
  border-bottom: 1px solid #2A2D3E !important;
}

.inv-logs table.dataTable tbody tr,
.inv-logs table.dataTable tbody tr:hover { background: transparent !important; }

html[data-theme="dark"] .inv-logs table.dataTable tbody td {
  color: #C4C8D6 !important; border-bottom-color: #2A2D3E !important;
}
html[data-theme="dark"] .inv-logs table.dataTable tbody tr:hover td { background: #222535 !important; }

.inv-logs table.dataTable.no-footer { border-bottom: none !important; }

.inv-logs .inv-dt-toolbar {
  display: flex; align-items: center; justify-content: space-between;
  gap: 12px; margin-bottom: 10px; flex-wrap: wrap;
}
.inv-logs .inv-dt-toolbar--right { justify-content: flex-end; }

.inv-logs .dataTables_filter,
.inv-logs .dataTables_length { display: flex; align-items: center; }

.inv-logs .dataTables_filter label,
.inv-logs .dataTables_length label {
  font-size: 12.5px; font-weight: 600; color: #78716C;
  display: flex; align-items: center; gap: 6px;
  margin-bottom: 0; white-space: nowrap;
}
html[data-theme="dark"] .inv-logs .dataTables_filter label,
html[data-theme="dark"] .inv-logs .dataTables_length label { color: #8B90A8 !important; }

.inv-logs .dataTables_filter input,
.inv-logs .dataTables_length select {
  border: 1.5px solid #E7E0D8 !important; border-radius: 10px !important;
  padding: 5px 9px !important; font-size: 12px !important;
  font-family: 'Inter', system-ui, sans-serif !important;
  color: #44403C !important; background: #fff !important;
  margin: 0 !important; outline: none;
  transition: border-color .18s, box-shadow .18s, background-color .22s, color .22s;
}
.inv-logs .dataTables_filter input:focus,
.inv-logs .dataTables_length select:focus {
  border-color: #EA580C !important;
  box-shadow: 0 0 0 3px rgba(234,88,12,.10) !important;
}

html[data-theme="dark"] .inv-logs .dataTables_filter input,
html[data-theme="dark"] .inv-logs .dataTables_length select {
  background: #13151E !important; color: #E8EAF0 !important; border-color: #2A2D3E !important;
}
html[data-theme="dark"] .inv-logs .dataTables_filter input:focus,
html[data-theme="dark"] .inv-logs .dataTables_length select:focus {
  border-color: #FB923C !important; box-shadow: 0 0 0 3px rgba(251,146,60,.12) !important;
}

.inv-logs .dataTables_info { color: #78716C !important; font-size: 12px !important; padding-top: 8px !important; }
html[data-theme="dark"] .inv-logs .dataTables_info { color: #8B90A8 !important; }

.inv-logs .dataTables_paginate { padding-top: 8px !important; display: flex; gap: 4px; flex-wrap: wrap; }
.inv-logs .dataTables_paginate .paginate_button {
  border: 1.5px solid #E7E0D8 !important; border-radius: 8px !important;
  padding: 4px 10px !important; margin: 0 !important;
  font-size: 12px !important; color: #44403C !important;
  cursor: pointer; background: #fff !important; line-height: 1.4 !important;
  transition: background .15s, border-color .15s, color .15s;
}
.inv-logs .dataTables_paginate .paginate_button:hover:not(.current):not(.disabled) {
  background: #FFF7ED !important; border-color: #FDBA74 !important; color: #EA580C !important;
}
.inv-logs .dataTables_paginate .paginate_button.current {
  background: #EA580C !important; border-color: #EA580C !important; color: #fff !important;
}
.inv-logs .dataTables_paginate .paginate_button.disabled { opacity: .4; cursor: not-allowed; }

html[data-theme="dark"] .inv-logs .dataTables_paginate .paginate_button {
  background: #1A1D27 !important; color: #C4C8D6 !important; border-color: #2A2D3E !important;
}
html[data-theme="dark"] .inv-logs .dataTables_paginate .paginate_button:hover:not(.current):not(.disabled) {
  background: rgba(251,146,60,0.10) !important; border-color: rgba(251,146,60,0.30) !important; color: #FB923C !important;
}
html[data-theme="dark"] .inv-logs .dataTables_paginate .paginate_button.current {
  background: #FB923C !important; border-color: #FB923C !important; color: #0F1117 !important;
}

/* Narrow screens: DataTables controls stack */
@media screen and (max-width: 900px) {
  .inv-logs .inv-dt-toolbar--right { justify-content: space-between; }
  .inv-logs .dataTables_info { float: none !important; text-align: center; }
  .inv-logs .dataTables_paginate { float: none !important; justify-content: center; }
}

/* Phones: one compact toolbar row (small "show" box + wide search box),
   a centred "Showing …" line, and a short pager with big Previous / Next
   buttons (numbered buttons are hidden, only the current page stays). */
@media screen and (max-width: 700px) {
  .inv-logs .inv-dt-toolbar { flex-wrap: nowrap; gap: 8px; margin-bottom: 12px; }

  .inv-logs .dataTables_length { flex: 0 0 auto; }
  .inv-logs .dataTables_length label { font-size: 0; gap: 0; }
  .inv-logs .dataTables_length select { font-size: 13px !important; height: 40px; padding: 0 10px !important; }

  .inv-logs .dataTables_filter { flex: 1; min-width: 0; }
  .inv-logs .dataTables_filter label { width: 100%; font-size: 0; gap: 0; }
  .inv-logs .dataTables_filter input {
    flex: 1; width: 100% !important; min-width: 0; height: 40px;
    font-size: 14px !important; padding: 0 12px !important;
  }

  .inv-logs .dataTables_info { padding-top: 6px !important; font-size: 12px !important; }
  .inv-logs .dataTables_paginate { gap: 6px; padding-top: 10px !important; flex-wrap: nowrap; }
  .inv-logs .dataTables_paginate span { display: flex; gap: 6px; }
  .inv-logs .dataTables_paginate .paginate_button {
    min-width: 40px; min-height: 40px; display: inline-flex !important;
    align-items: center; justify-content: center; font-size: 13px !important;
  }
  .inv-logs .dataTables_paginate .paginate_button.previous,
  .inv-logs .dataTables_paginate .paginate_button.next { padding: 0 16px !important; }
  .inv-logs .dataTables_paginate span .paginate_button:not(.current),
  .inv-logs .dataTables_paginate .ellipsis { display: none !important; }
}

/* ══════════════════════════════════════════════════════
   GLOBAL PRINT: page setup + table styling.
   Selectors start with `html #inventory-print-area` so they always
   beat the DataTables / dark-theme rules above (id specificity).
══════════════════════════════════════════════════════ */
@media print {
  @page {
    size: auto;
    margin: 17mm 14mm 18mm;
    @top-left     { content: "Sheem Steel Construction Company"; font: 600 8px 'Inter', Arial, sans-serif; color: #94a3b8; }
    @top-right    { content: "Inventory Logs"; font: 600 8px 'Inter', Arial, sans-serif; color: #94a3b8; }
    @bottom-left  { content: "Confidential · For internal use only"; font: 600 8px 'Inter', Arial, sans-serif; color: #94a3b8; }
    @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 700 8.5px 'Inter', Arial, sans-serif; color: #475569; }
  }
  /* The letterhead already carries the branding on page 1 */
  @page :first {
    @top-left  { content: none; }
    @top-right { content: none; }
  }

  /* The app shell often fixes html/body height with overflow hidden so the
     sidebar layout can scroll internally; print would then only capture the
     visible viewport. Force natural height so the whole report prints. */
  html, body { height: auto !important; overflow: visible !important; background: #fff !important; }
  body * { overflow: visible !important; }

  body * { visibility: hidden !important; }
  #inventory-print-area,
  #inventory-print-area * { visibility: visible !important; }
  #inventory-print-area {
    position: absolute !important;
    top: 0 !important; left: 0 !important;
    width: 100% !important; max-width: 100% !important;
    margin: 0 !important; padding: 0 !important;
    background: #fff !important;
    display: flex !important;
  }

  /* DataTables chrome is never printed */
  .dataTables_filter, .dataTables_length,
  .dataTables_paginate, .dataTables_info { display: none !important; }

  /* Tables */
  html #inventory-print-area table { width: 100% !important; border-collapse: collapse !important; }
  html #inventory-print-area thead { display: table-header-group !important; }
  html #inventory-print-area tfoot { display: table-footer-group !important; }
  html #inventory-print-area tr { break-inside: avoid !important; page-break-inside: avoid !important; }

  html #inventory-print-area .data-table thead th,
  html #inventory-print-area table.dataTable thead th {
    background: #0f172a !important; color: #ffffff !important;
    font-size: 8px !important; font-weight: 800 !important; letter-spacing: .07em !important;
    text-transform: uppercase !important; text-align: left !important;
    padding: 7px 8px !important; border: none !important; border-radius: 0 !important;
    white-space: normal !important;
  }
  html #inventory-print-area table.dataTable thead th::after,
  html #inventory-print-area table.dataTable thead th::before { display: none !important; content: none !important; }

  html #inventory-print-area .data-table tbody td {
    padding: 6px 8px !important; border-bottom: 1px solid #e2e8f0 !important;
    background: transparent !important; color: #334155 !important;
    vertical-align: top !important; border-radius: 0 !important;
  }
  html #inventory-print-area .data-table tbody tr:nth-child(even) td { background: #f8fafc !important; }
  html #inventory-print-area .data-table tbody td.cell-muted    { color: #475569 !important; }
  html #inventory-print-area .data-table tbody td.cell-faint    { color: #94a3b8 !important; }
  html #inventory-print-area .data-table tbody td.cell-positive { color: #047857 !important; font-weight: 700 !important; }
  html #inventory-print-area .data-table tbody td.cell-negative { color: #be123c !important; font-weight: 700 !important; }
  html #inventory-print-area .data-table tbody td.cell-product  { color: #0f172a !important; }

  html #inventory-print-area .data-table .svc-total td {
    background: #f1f5f9 !important; color: #0f172a !important;
    font-weight: 800 !important; padding: 8px 8px !important;
    border-top: 2px solid #0f172a !important; border-bottom: none !important; border-radius: 0 !important;
  }
}
</style>