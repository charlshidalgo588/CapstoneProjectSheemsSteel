<template>
  <div
    class="app-shell"
    v-bind="shellAttrs"
    :style="{ '--sw': sidebarWidth, '--sw-open': SIDEBAR_WIDTH_OPEN + 'px' }"
    @mouseover="onTipOver"
    @focusin="onTipOver"
    @mouseleave="hideTip"
    @focusout="hideTip"
    @click="hideTip"
  >
    <!-- Keyboard users: jump straight past the sidebar + topbar. -->
    <a href="#main-content" class="skip-link">Skip to content</a>

    <!-- GLOBAL LOADING OVERLAY — only for the initial auth check on first load. -->
    <transition name="loader-fade">
      <div v-if="initializing" class="loading-overlay" role="status" aria-label="Loading">
        <div class="loading-bar"><div class="loading-bar-fill"></div></div>
        <img :src="logo" class="loading-logo" alt="Sheem Steel" />
        <div class="loading-dots">
          <span class="dot" style="--i:0"></span>
          <span class="dot" style="--i:1"></span>
          <span class="dot" style="--i:2"></span>
        </div>
        <p class="loading-text">Loading…</p>
      </div>
    </transition>

    <!-- SLIM TOP PROGRESS BAR — non-blocking busy indicator for every other API call. -->
    <transition name="topbar-fade">
      <div v-if="apiBusy" class="top-progress-bar" aria-hidden="true">
        <div class="top-progress-fill"></div>
      </div>
    </transition>

    <!-- MOBILE SIDEBAR BACKDROP -->
    <transition name="fade">
      <div
        v-if="isMobile && sidebarOpen"
        class="mobile-backdrop"
        aria-hidden="true"
        @click="sidebarOpen = false"
      />
    </transition>

    <!-- ═══════════════════════════════════════════════════
         SIDEBAR — neutral surface, brand on top, orange active page.
    ════════════════════════════════════════════════════ -->
    <aside
      class="sidebar"
      :class="{ 'sidebar--mobile': isMobile, 'sidebar--open': sidebarOpen }"
      aria-label="Main navigation"
    >
      <router-link to="/home" class="sidebar-brand" :class="{ 'sidebar-brand--open': sidebarOpen }" aria-label="Sheem Steel home">
        <img :src="logo" class="brand-logo" alt="" />
        <span class="brand-text">
          <span class="brand-name">Sheem Steel</span>
          <span class="brand-sub">Construction Supply</span>
        </span>
      </router-link>

      <!-- Only the links this role is allowed to open are rendered. -->
      <nav class="sidebar-nav">
        <NavLink to="/home" icon="fa-solid fa-house" label="Dashboard" :collapsed="!sidebarOpen" />

        <div v-if="showInventoryMenu || showSalesMenu" class="nav-divider" role="separator" />

        <SidebarDropdown
          v-if="showInventoryMenu"
          label="Inventory"
          icon="fa-solid fa-boxes-stacked"
          :open="inventoryOpen"
          :collapsed="!sidebarOpen"
          :class="{ 'nav-group--active': inventoryActive }"
          @toggle="inventoryOpen = !inventoryOpen"
        >
          <NavLink v-if="can('/products')"   to="/products"        menu-item label="Product List" icon="fa-solid fa-list"        :collapsed="false" />
          <NavLink v-if="can('/products')"   to="/products/create" menu-item label="Add Item"     icon="fa-solid fa-plus"        :collapsed="false" />
          <NavLink v-if="can('/categories')" to="/categories"      menu-item label="Categories"   icon="fa-solid fa-layer-group" :collapsed="false" />
        </SidebarDropdown>
        <SidebarDropdown
          v-if="showSalesMenu"
          label="Sales"
          icon="fa-solid fa-cart-shopping"
          :open="salesOpen"
          :collapsed="!sidebarOpen"
          :class="{ 'nav-group--active': salesActive }"
          @toggle="salesOpen = !salesOpen"
        >
          <NavLink v-if="can('/point-of-sale')"     to="/point-of-sale"     menu-item label="POS"         icon="fa-solid fa-cash-register" :collapsed="false" />
          <NavLink v-if="can('/sales-transaction')" to="/sales-transaction" menu-item label="Transaction" icon="fa-solid fa-receipt"       :collapsed="false" />
          <NavLink v-if="can('/customers')"         to="/customers"         menu-item label="Customers"   icon="fa-solid fa-users"         :collapsed="false" />
        </SidebarDropdown>

        <div v-if="showManagement" class="nav-divider" role="separator" />

        <NavLink v-if="can('/suppliers')"      to="/suppliers"      label="Suppliers"      icon="fa-solid fa-truck-field" :collapsed="!sidebarOpen" />
        <NavLink v-if="can('/reports')"        to="/reports"        label="Reports"        icon="fa-solid fa-chart-line"  :collapsed="!sidebarOpen" />
        <NavLink v-if="can('/inventory-logs')" to="/inventory-logs" label="Inventory Logs" icon="fa-solid fa-folder-open" :collapsed="!sidebarOpen" />
      </nav>

      <!-- SIDEBAR FOOTER — copyright only -->
      <div class="sidebar-footer">
        <p class="sidebar-copy" :class="{ 'sidebar-copy--mini': !sidebarOpen }">
          <template v-if="sidebarOpen">© {{ copyrightYear }} Sheem Steel</template>
          <template v-else>©&nbsp;{{ String(copyrightYear).slice(2) }}</template>
        </p>
      </div>
    </aside>

    <!-- SIDEBAR EDGE TOGGLE (desktop) — small arrow straddling the sidebar's
         right border, level with the brand row. Slides with the sidebar width
         and flips direction. Lives outside <aside> because the aside clips
         its overflow. -->
    <button
      v-if="!isMobile"
      class="sidebar-toggle"
      :class="{ 'sidebar-toggle--open': sidebarOpen }"
      :aria-expanded="sidebarOpen"
      aria-label="Toggle sidebar"
      :data-tip="sidebarOpen ? 'Collapse sidebar' : 'Expand sidebar'"
      data-tip-desc="Show or hide menu labels"
      data-tip-icon="fa-solid fa-table-columns"
      data-tip-right
      @click="sidebarOpen = !sidebarOpen"
    >
      <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
    </button>

    <!-- THEMED TOOLTIP — replaces the browser's plain native `title` tooltip.
         Driven by event delegation on .app-shell (see onTipOver), so any
         element can opt in with data-tip / data-tip-desc / data-tip-icon. -->
    <transition name="tip">
      <div
        v-if="tip.show"
        class="nav-tip"
        :class="`nav-tip--${tip.place}`"
        role="tooltip"
        :style="tip.style"
      >
        <span class="nav-tip-icon" :class="{ 'nav-tip-icon--initials': tip.initials }" aria-hidden="true">
          <template v-if="tip.initials">{{ tip.initials }}</template>
          <i v-else :class="tip.icon"></i>
        </span>
        <span class="nav-tip-text">
          <span class="nav-tip-label">{{ tip.label }}</span>
          <span v-if="tip.desc" class="nav-tip-desc">{{ tip.desc }}</span>
        </span>
        <span v-if="tip.current" class="nav-tip-current">You're here</span>
      </div>
    </transition>

    <!-- TELEPORTED ACCOUNT POPUP — escapes any overflow:hidden ancestor -->
    <Teleport to="body">
      <transition name="dropdown">
        <div v-if="userMenuOpen" class="user-popup-menu" ref="userPopupRef" role="menu" :style="userMenuStyle">
          <div class="user-popup-header">
            <div class="pmenu-avatar-wrap">
              <div class="profile-menu-avatar user-avatar-vector" aria-hidden="true">
                <svg class="avatar-svg" viewBox="0 0 40 40" focusable="false">
                  <circle cx="20" cy="15.5" r="5.8" fill="#fff" fill-opacity=".96" />
                  <path d="M8.5 40c0-7.2 5-11.8 11.5-11.8S31.5 32.8 31.5 40z" fill="#fff" fill-opacity=".96" />
                </svg>
              </div>
              <span class="pmenu-status-dot"></span>
            </div>
            <div class="user-popup-id">
              <p class="profile-menu-name">{{ user?.name || 'User' }}</p>
              <p class="profile-menu-email">{{ user?.email || '' }}</p>
              <p class="profile-menu-role">{{ user?.role || 'User' }}</p>
            </div>
          </div>
          <div class="pmenu-divider" />
          <router-link to="/settings" class="pmenu-item" role="menuitem" @click="userMenuOpen = false">
            <span class="pmenu-icon-wrap"><i class="fa-solid fa-gear"></i></span>
            Settings
          </router-link>
          <div class="pmenu-divider" />
          <button class="pmenu-item pmenu-item--danger" role="menuitem" @click="openLogoutModal">
            <span class="pmenu-icon-wrap pmenu-icon-wrap--danger"><i class="fa-solid fa-right-from-bracket"></i></span>
            Sign out
          </button>
        </div>
      </transition>
    </Teleport>

    <!-- LIVE NOTIFICATION TOASTS
         A new notification drops in at the top center, stays briefly, then
         slides into the bell icon (which rings). Hover/focus pauses it. -->
    <div
      class="toast-stack"
      role="region"
      aria-label="New notifications"
      aria-live="polite"
    >
      <div
        v-for="t in toasts"
        :key="t.id"
        class="toast"
        :class="[`toast--${t.type}`, { 'toast--flying': t.flying }]"
        :style="t.style"
        :data-toast-id="t.id"
        role="status"
        tabindex="0"
        @click.stop="openToast(t)"
        @keydown.enter.prevent="openToast(t)"
        @keydown.space.prevent="openToast(t)"
        @mouseenter="pauseToast(t.id)"
        @mouseleave="resumeToast(t.id)"
        @focusin="pauseToast(t.id)"
        @focusout="resumeToast(t.id)"
      >
        <span class="toast-icon" aria-hidden="true">
          <i :class="notifIcon(t.type)"></i>
        </span>
        <div class="toast-body">
          <p class="toast-title">{{ t.title }}</p>
          <p class="toast-desc">{{ t.desc }}</p>
        </div>
        <button class="toast-close" aria-label="Dismiss notification" @click.stop="flyToast(t.id)">
          <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
      </div>
    </div>

    <!-- MAIN COLUMN -->
    <div class="main-column">

      <!-- TOP BAR — menu toggle, search, date (centered in the free space),
           then bell + account on the right. -->
      <header class="topbar" :class="{ 'topbar--scrolled': pageScrolled }">
        <!-- Mobile only: the drawer has no edge arrow, so it keeps a menu button. -->
        <button
          v-if="isMobile"
          class="icon-btn menu-btn"
          :aria-expanded="sidebarOpen"
          aria-label="Toggle sidebar"
          :data-tip="sidebarOpen ? 'Collapse sidebar' : 'Expand sidebar'"
          data-tip-desc="Show or hide menu labels"
          data-tip-icon="fa-solid fa-table-columns"
          @click="sidebarOpen = !sidebarOpen"
        >
          <i class="fa-solid fa-bars"></i>
        </button>

        <!-- Product search only for roles that can open the product list -->
        <div v-if="can('/products')" class="search-wrap">
          <i class="fa-solid fa-magnifying-glass search-icon" aria-hidden="true"></i>
          <input
            ref="searchInputRef"
            v-model="search"
            type="search"
            aria-label="Search products"
            @keyup.enter="goToProducts"
            @keydown.esc="$event.target.blur()"
            @focus="searchFocused = true"
            @blur="searchFocused = false"
            class="search-input"
            placeholder="Search products (e.g. rebar, roofing)"
          />
          <button v-if="search" class="search-clear" aria-label="Clear search" @click="clearSearch">
            <i class="fa-solid fa-xmark"></i>
          </button>
          <kbd v-else-if="!searchFocused" class="search-kbd" aria-hidden="true">{{ searchShortcut }}</kbd>
        </div>

        <!-- TODAY'S DATE — sits in the free space between the search bar and
             the notification bell, centered. Also acts as the flexible spacer
             that keeps the actions pinned to the right. -->
        <div class="topbar-date-wrap">
          <span class="topbar-date" :aria-label="'Today is ' + todayLabel + ', ' + timeLabel">
            <i class="fa-regular fa-calendar" aria-hidden="true"></i>
            <span class="topbar-date-full">{{ todayLabel }}</span>
            <span class="topbar-date-short">{{ todayShort }}</span>
            <span class="topbar-date-sep" aria-hidden="true"></span>
            <i class="fa-regular fa-clock" aria-hidden="true"></i>
            <span class="topbar-time">{{ timeLabel }}</span>
          </span>
        </div>

        <div class="topbar-actions">
          <!-- Only appears when the connection drops. -->
          <transition name="fade">
            <span v-if="!isOnline" class="status-chip status-chip--offline" role="status">
              <i class="fa-solid fa-wifi" aria-hidden="true"></i>
              Offline
            </span>
          </transition>

          <!-- NOTIFICATIONS -->
          <div class="notif-wrap" ref="notifWrapRef">
            <button
              ref="bellBtnRef"
              class="icon-btn icon-btn--bare"
              aria-label="Notifications"
              data-tip="Notifications"
              :data-tip-desc="unreadCount > 0 ? unreadCount + ' unread' : 'No new alerts'"
              data-tip-icon="fa-solid fa-bell"
              aria-haspopup="true"
              :aria-expanded="notifOpen"
              :class="{ 'icon-btn--active': notifOpen }"
              @click="toggleNotif"
            >
              <i class="fa-solid fa-bell" :class="{ 'bell-ring': bellRing }"></i>
              <span v-if="unreadCount > 0" class="notif-badge" :class="{ 'notif-badge--pop': bellRing }">{{ unreadCount > 9 ? '9+' : unreadCount }}</span>
            </button>

            <transition name="dropdown">
              <div v-if="notifOpen" class="notif-menu">
                <div class="notif-menu-header">
                  <div class="notif-menu-heading">
                    <p class="notif-menu-title">Notifications</p>
                    <span v-if="unreadCount > 0" class="notif-count">{{ unreadCount }} new</span>
                  </div>
                  <button v-if="unreadCount > 0" class="notif-mark-all" @click="notificationsStore.markAllRead()">Mark all as read</button>
                </div>
                <div class="pmenu-divider" />

                <div v-if="notifications.length === 0" class="notif-empty">
                  <i class="fa-regular fa-bell-slash"></i>
                  <p>You're all caught up</p>
                  <span>New sales and stock alerts will show up here.</span>
                </div>

                <ul v-else class="notif-list">
                  <li
                    v-for="n in notifications"
                    :key="n.id"
                    class="notif-item"
                    :class="[`notif-item--${n.type}`, { 'notif-item--unread': !n.read_at }]"
                    tabindex="0"
                    @click="goToNotification(n)"
                    @keydown.enter="goToNotification(n)"
                  >
                    <span class="notif-item-icon" :class="`notif-item-icon--${n.type}`">
                      <i :class="notifIcon(n.type)"></i>
                    </span>
                    <div class="notif-item-body">
                      <p class="notif-item-title" :class="`notif-item-title--${n.type}`">{{ n.title }}</p>
                      <p class="notif-item-desc">{{ n.description }}</p>
                      <p class="notif-item-time">{{ timeAgo(n.created_at) }}</p>
                    </div>
                    <span v-if="!n.read_at" class="notif-item-dot" :class="`notif-item-dot--${n.type}`" aria-label="Unread"></span>
                  </li>
                </ul>
              </div>
            </transition>
          </div>

          <!-- ACCOUNT — user avatar + chevron; opens Settings / Sign out. -->
          <button
            ref="userMiniRef"
            class="profile-btn"
            :class="{ 'profile-btn--open': userMenuOpen }"
            aria-haspopup="menu"
            :aria-expanded="userMenuOpen"
            aria-label="Account menu"
            :data-tip="user?.name || 'User'"
            data-tip-desc="Account and sign out"
            :data-tip-initials="initials"
            @click="toggleUserMenu"
          >
            <span class="user-avatar-wrap">
              <span class="user-avatar-sm user-avatar-vector" aria-hidden="true">
                <svg class="avatar-svg" viewBox="0 0 40 40" focusable="false">
                  <circle cx="20" cy="15.5" r="5.8" fill="#fff" fill-opacity=".96" />
                  <path d="M8.5 40c0-7.2 5-11.8 11.5-11.8S31.5 32.8 31.5 40z" fill="#fff" fill-opacity=".96" />
                </svg>
              </span>
              <span class="user-status-dot" :class="{ 'user-status-dot--offline': !isOnline }"></span>
            </span>
          </button>
        </div>
      </header>

      <!-- PAGE CONTENT -->
      <main id="main-content" class="page-content" tabindex="-1" @scroll.passive="onPageScroll">
        <div class="content-inner">
          <slot />
        </div>
      </main>
    </div>

    <!-- GLOBAL FLOATING "GO TO POS" BUTTON — full pill briefly, then docks to
         the right edge as an icon-only tab. Hidden for roles without POS access. -->
    <router-link
      v-if="!isPosPage && can('/point-of-sale')"
      to="/point-of-sale"
      class="pos-fab"
      :class="{ 'pos-fab--docked': posFabDocked }"
      aria-label="Go to POS"
      @mouseenter="expandPosFab"
      @mouseleave="schedulePosFabDock"
      @focus="expandPosFab"
      @blur="schedulePosFabDock"
    >
      <span class="pos-fab-icon"><i class="fa-solid fa-cash-register"></i></span>
      <span class="pos-fab-label">Go to POS</span>
    </router-link>

  </div>

  <!-- LOGOUT MODAL -->
  <transition name="fade">
    <div v-if="showLogoutModal" class="modal-backdrop" @click.self="!loggingOut && (showLogoutModal = false)">
      <div class="modal" role="dialog" aria-modal="true" aria-labelledby="logout-title" aria-describedby="logout-desc">
        <div class="modal-icon-wrap">
          <i class="fa-solid fa-right-from-bracket" style="font-size:18px;color:var(--brand)"></i>
        </div>
        <h2 id="logout-title" class="modal-title">Sign out of Sheem Steel?</h2>
        <p id="logout-desc" class="modal-desc">You'll need to sign in again to use the system.</p>
        <div class="modal-actions">
          <button ref="logoutCancelRef" class="btn-ghost" :disabled="loggingOut" @click="showLogoutModal = false">Cancel</button>
          <button class="btn-danger" :disabled="loggingOut" @click="confirmLogout">
            <i v-if="loggingOut" class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
            <span>{{ loggingOut ? 'Signing out…' : 'Sign out' }}</span>
          </button>
        </div>
      </div>
    </div>
  </transition>
</template>

<!-- Plain (non-setup) script: this state lives at MODULE level on purpose.
     Layout.vue remounts on every navigation, so anything declared inside
     <script setup> would reset each time and re-toast old notifications.
     Here it survives for the whole browser session. -->
<script>
const seenNotifIds = new Set()   // ids we've already shown / ignored
let notifPrimed = false          // true once the first fetch has been recorded
</script>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick, useAttrs } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { storeToRefs } from 'pinia'
import api from '@/api/axios'

import NavLink from './NavLink.vue'
import SidebarDropdown from './SidebarDropdown.vue'
import logo from '@/assets/sheems_logo.png'
import { useDarkMode } from '@/composables/useDarkMode'
import { useAuthStore } from '@/stores/auth'
import { useNotificationsStore } from '@/stores/notifications'
import { canAccess } from '@/utils/permissions'

defineOptions({ inheritAttrs: false })

// Attributes passed down by the parent are forwarded to the shell root —
// EXCEPT `title`. A page-level title (e.g. <Layout title="Home">) would
// otherwise turn into a plain native browser tooltip over every part of the
// shell that doesn't have its own.
const attrs = useAttrs()
const shellAttrs = computed(() => {
  // eslint-disable-next-line no-unused-vars
  const { title, ...rest } = attrs
  return rest
})

const router = useRouter()
const route  = useRoute()

// Single source of truth for the current user — shared with the router guard.
const authStore = useAuthStore()
const { user, authenticated } = storeToRefs(authStore)

/* ─────────────────────────────────────────────────────────
   ROLE-BASED ACCESS — mirrors the router guard and the backend
   EnsureRole middleware. Hiding a link is only a convenience; the
   real lock is on the server.
───────────────────────────────────────────────────────── */
const role = computed(() => user.value?.role || '')
const can  = (path) => canAccess(role.value, path)
const showInventoryMenu = computed(() => can('/products') || can('/categories'))
const showSalesMenu     = computed(() => can('/point-of-sale') || can('/sales-transaction') || can('/customers'))
const showManagement    = computed(() => can('/suppliers') || can('/reports') || can('/inventory-logs'))

// "Charls Admin" → "CA". Falls back to a generic "U".
const initials = computed(() => {
  const parts = (user.value?.name || '').trim().split(/\s+/).filter(Boolean)
  if (!parts.length) return 'U'
  return (parts[0][0] + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase()
})
const copyrightYear = new Date().getFullYear()
const searchShortcut = /Mac|iPhone|iPad/i.test(navigator.platform || '') ? '⌘ K' : 'Ctrl K'

/* ─────────────────────────────────────────────────────────
   TODAY'S DATE (topbar) — "Saturday, December 5, 2026", with a
   compact "Sat, Dec 5" form used on narrower screens.
───────────────────────────────────────────────────────── */
// `now` ticks every second so the clock stays exact and the date rolls over
// at midnight without a page reload.
const now = ref(new Date())
const todayLabel = computed(() => now.value.toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }))
const todayShort = computed(() => now.value.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' }))
// "3:45 PM"
const timeLabel  = computed(() => now.value.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' }))
const clockTimer = setInterval(() => { now.value = new Date() }, 1000)

/* ─────────────────────────────────────────────────────────
   ACTIVE PAGE — which sidebar group the current route belongs to.
───────────────────────────────────────────────────────── */
const INVENTORY_PATHS = ['/products', '/categories']
const SALES_PATHS     = ['/point-of-sale', '/sales-transaction', '/customers']

// True when the current path IS the base path or a sub-path of it.
const pathMatches = (base) =>
  route.path === base || route.path.startsWith(base + '/')

const inventoryActive = computed(() => INVENTORY_PATHS.some(pathMatches))
const salesActive     = computed(() => SALES_PATHS.some(pathMatches))

// Notification state lives in a Pinia store (a singleton for the whole app session).
const notificationsStore = useNotificationsStore()
const { notifications, unreadCount } = storeToRefs(notificationsStore)

const search          = ref('')
const inventoryOpen   = ref(false)
const salesOpen       = ref(false)
const showLogoutModal = ref(false)
const loggingOut      = ref(false)
// Safe default focus target for the sign-out dialog (the non-destructive button).
const logoutCancelRef = ref(null)

function openLogoutModal() {
  userMenuOpen.value = false
  showLogoutModal.value = true
}
watch(showLogoutModal, async (open) => {
  if (!open) return
  await nextTick()
  logoutCancelRef.value?.focus()
})

/* ─────────────────────────────────────────────────────────
   CONNECTION STATUS — a POS needs to say so when it's offline.
───────────────────────────────────────────────────────── */
const isOnline = ref(navigator.onLine)
function onOnline()  { isOnline.value = true;  notificationsStore.fetchNotifications() }
function onOffline() { isOnline.value = false }

/* TOPBAR SCROLL SHADOW — flips on once the page content has scrolled. */
const pageScrolled = ref(false)
function onPageScroll(e) {
  pageScrolled.value = e.target.scrollTop > 4
}

/* ─────────────────────────────────────────────────────────
   RESPONSIVE BREAKPOINT — drives the sidebar's mode.
   >768px:  sidebar lives in normal flow; `sidebarOpen` toggles between
            the expanded / 68px icon-only widths. DEFAULT: collapsed.
   ≤768px:  sidebar becomes a fixed off-canvas drawer; `sidebarOpen`
            means "drawer open/closed". DEFAULT: closed.
───────────────────────────────────────────────────────── */
const MOBILE_BREAKPOINT = 768
const isMobile    = ref(window.innerWidth <= MOBILE_BREAKPOINT)
const sidebarOpen = ref(false)

// Sidebar widths (px). Change these two numbers to resize everything.
const SIDEBAR_WIDTH_OPEN      = 240
const SIDEBAR_WIDTH_COLLAPSED = 72

const sidebarWidth = computed(() =>
  (sidebarOpen.value ? SIDEBAR_WIDTH_OPEN : SIDEBAR_WIDTH_COLLAPSED) + 'px'
)

function onWindowResize() {
  const mobile = window.innerWidth <= MOBILE_BREAKPOINT
  if (mobile === isMobile.value) return
  isMobile.value = mobile
  // Crossing the breakpoint changes what sidebarOpen *means*, so reset.
  sidebarOpen.value = false
}

// On mobile, close the drawer automatically after navigating.
watch(() => route.path, () => {
  if (isMobile.value) sidebarOpen.value = false
})

/* Auto-open the dropdown that contains the current page (only while the
   sidebar is expanded). Never forces a dropdown CLOSED. */
function syncOpenGroups() {
  if (!sidebarOpen.value) return
  if (inventoryActive.value) inventoryOpen.value = true
  if (salesActive.value)     salesOpen.value = true
}
watch(() => route.path, syncOpenGroups, { immediate: true })
watch(sidebarOpen, syncOpenGroups)

/* GLOBAL "GO TO POS" BUTTON VISIBILITY */
const isPosPage = computed(() => route.path.startsWith('/point-of-sale'))

/* ─────────────────────────────────────────────────────────
   "GO TO POS" BUTTON — AUTO-DOCK
   Starts expanded, then after POS_FAB_DOCK_DELAY of no interaction it
   tucks against the right edge as an icon-only tab.
───────────────────────────────────────────────────────── */
const POS_FAB_DOCK_DELAY = 3000
const posFabDocked = ref(false)
let posFabTimer = null

function clearPosFabTimer() {
  if (posFabTimer) { clearTimeout(posFabTimer); posFabTimer = null }
}
function schedulePosFabDock() {
  clearPosFabTimer()
  posFabTimer = setTimeout(() => {
    posFabDocked.value = true
    posFabTimer = null
  }, POS_FAB_DOCK_DELAY)
}
function expandPosFab() {
  clearPosFabTimer()
  posFabDocked.value = false
}

watch(isPosPage, (onPos) => {
  if (onPos) { clearPosFabTimer(); return }
  expandPosFab()
  schedulePosFabDock()
})

/* DARK MODE — the toggle UI lives only on the Settings page. */
const { initDarkMode } = useDarkMode()

/* ─── LOADING ─────────────────────────────────────────────
   - `initializing`: true only until the very first /api/user check resolves.
   - `apiBusy`: drives the slim, non-blocking top progress bar afterwards.
   SHOW_DELAY / HIDE_GRACE stop quick requests from flickering the bar.
─────────────────────────────────────────────────────────── */
const initializing = ref(true)
const apiBusy       = ref(false)
let requestCount     = 0
let showTimer        = null
let hideTimer        = null

const SHOW_DELAY = 150
const HIDE_GRACE = 120

function startLoading() {
  requestCount++
  if (hideTimer) { clearTimeout(hideTimer); hideTimer = null }
  if (apiBusy.value || showTimer) return
  showTimer = setTimeout(() => {
    showTimer = null
    if (requestCount > 0) apiBusy.value = true
  }, SHOW_DELAY)
}
function stopLoading() {
  requestCount = Math.max(0, requestCount - 1)
  if (requestCount > 0) return

  if (showTimer) { clearTimeout(showTimer); showTimer = null }
  if (!apiBusy.value) return

  if (hideTimer) clearTimeout(hideTimer)
  hideTimer = setTimeout(() => { apiBusy.value = false; hideTimer = null }, HIDE_GRACE)
}

let reqI = null, resI = null

/* ─── ACCOUNT POPUP (topbar profile button) ───────────────
   Opens BELOW the trigger, right-aligned to the button's right edge.
──────────────────────────────────────────────────────────── */
const userMenuOpen = ref(false)
const userMiniRef  = ref(null)
const userPopupRef = ref(null)
const userMenuCoords = ref({ top: 0, right: 0 })

const userMenuStyle = computed(() => ({
  top:   userMenuCoords.value.top + 'px',
  right: userMenuCoords.value.right + 'px',
}))

function measureUserMenu() {
  const el = userMiniRef.value
  if (!el) return
  const rect = el.getBoundingClientRect()
  userMenuCoords.value = {
    top:   rect.bottom + 10,
    right: Math.max(10, window.innerWidth - rect.right),
  }
}

function toggleUserMenu() {
  if (!userMenuOpen.value) {
    measureUserMenu()
    notifOpen.value = false // only one popup at a time
  }
  userMenuOpen.value = !userMenuOpen.value
}

function toggleNotif() {
  if (!notifOpen.value) userMenuOpen.value = false // only one popup at a time
  notifOpen.value = !notifOpen.value
}

function onScrollOrResizeUserMenu() {
  if (userMenuOpen.value) measureUserMenu()
}
window.addEventListener('scroll', onScrollOrResizeUserMenu, true)
window.addEventListener('resize', onScrollOrResizeUserMenu)

/* ─── SEARCH — "/" OR CTRL/⌘+K TO FOCUS ────────────────────
   "/" works outside text fields (GitHub/Slack convention); Ctrl/⌘+K works
   anywhere. Escape closes whatever is open: the sign-out dialog, account
   menu, notifications, or the newest toast.
──────────────────────────────────────────────────────────── */
const searchInputRef = ref(null)
const searchFocused  = ref(false)

function isTypingTarget(el) {
  if (!el) return false
  const tag = el.tagName
  return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || el.isContentEditable
}

function onGlobalKeydown(e) {
  if (e.key === 'Escape') {
    if (showLogoutModal.value && !loggingOut.value) { showLogoutModal.value = false; return }
    if (userMenuOpen.value) { userMenuOpen.value = false; userMiniRef.value?.focus(); return }
    if (notifOpen.value)    { notifOpen.value = false; return }
    // Nothing else open: Escape sends the newest toast to the bell.
    const last = toasts.value[toasts.value.length - 1]
    if (last && !last.flying) flyToast(last.id)
    return
  }

  // Ctrl/⌘ + K
  if ((e.metaKey || e.ctrlKey) && !e.altKey && String(e.key).toLowerCase() === 'k') {
    if (!searchInputRef.value) return // search box isn't rendered for this role
    e.preventDefault()
    searchInputRef.value.focus()
    searchInputRef.value.select()
    return
  }

  if (e.key !== '/') return
  if (e.metaKey || e.ctrlKey || e.altKey) return
  if (isTypingTarget(document.activeElement)) return
  if (!searchInputRef.value) return
  e.preventDefault()
  searchInputRef.value.focus()
}

/* ─── THEMED TOOLTIPS ─────────────────────────────────────
   Event delegation on .app-shell: whichever target the pointer (or keyboard
   focus) lands on, we read its label, swap out the native `title` and show
   our own themed card beside it.

   Who gets one:
   - Any element with a `data-tip` attribute. Optional: data-tip-desc,
     data-tip-icon. `data-tip-collapsed` = only while the sidebar is collapsed.
   - Sidebar nav links, only while the sidebar is collapsed.
   Dropdown triggers are skipped on purpose — a tooltip would sit on top of
   their submenu. Never shown on mobile (no hover on touch).
──────────────────────────────────────────────────────────── */
const TIP_DESCRIPTIONS = {
  'dashboard':      'Sales, stock and daily overview',
  'suppliers':      'Delivery partners and contacts',
  'reports':        'Sales and profit analytics',
  'inventory logs': 'History of every stock change',
}
const tip = ref({ show: false, label: '', desc: '', icon: '', initials: '', current: false, place: 'right', style: {} })
let tipTimer = null
let tipEl = null

function hideTip() {
  if (tipTimer) { clearTimeout(tipTimer); tipTimer = null }
  tipEl = null
  tip.value.show = false
}

function onTipOver(e) {
  if (isMobile.value) return
  const target = e.target
  if (!(target instanceof Element)) return

  // Strip native `title`s on the target and every ancestor inside the
  // sidebar / topbar, BEFORE any early return.
  for (let n = target; n; n = n.parentElement) {
    if (n.hasAttribute('title') && n.closest('.sidebar, .topbar')) {
      if (!n.dataset.tipLabel) n.dataset.tipLabel = n.getAttribute('title')
      n.removeAttribute('title')
    }
    if (n === e.currentTarget) break
  }

  const el = target.closest('[data-tip], .sidebar-nav a')
  if (!el) { hideTip(); return }
  if (el === tipEl) return // already showing / pending for this one

  const inSidebar = !!el.closest('.sidebar')
  const hasTip    = el.hasAttribute('data-tip')

  // Sidebar nav links only need a tooltip while collapsed.
  if (inSidebar && sidebarOpen.value && (!hasTip || el.hasAttribute('data-tip-collapsed'))) {
    hideTip(); return
  }
  // The notification panel is open — don't float a tooltip over it.
  if (notifOpen.value && el.closest('.notif-wrap')) { hideTip(); return }
  // The account popup is open — no tooltip on its own trigger.
  if (userMenuOpen.value && el === userMiniRef.value) { hideTip(); return }

  const label = (
    el.getAttribute('data-tip') ||
    el.closest('[data-tip-label]')?.dataset.tipLabel ||
    el.querySelector('[data-tip-label]')?.dataset.tipLabel ||
    el.getAttribute('aria-label') ||
    el.textContent || ''
  ).replace(/\s+/g, ' ').trim()
  if (!label) { hideTip(); return }

  const icon =
    el.getAttribute('data-tip-icon') ||
    el.querySelector('i[class*="fa-"]')?.className ||
    ''
  const initialsTip = el.getAttribute('data-tip-initials') || ''
  const desc =
    el.getAttribute('data-tip-desc') ||
    TIP_DESCRIPTIONS[label.toLowerCase()] ||
    ''
  // "You're here" — dropdown menu items need an EXACT match, top-level links
  // also count sub-pages.
  const isTopLevel = !!el.closest('.sidebar-nav') && !el.closest('.sidebar-nav > div, .sidebar-nav [class*="dropdown"], .sidebar-nav [class*="menu"]')
  const current =
    el.getAttribute('aria-current') === 'page' ||
    el.classList.contains('router-link-exact-active') ||
    (isTopLevel && el.classList.contains('router-link-active'))

  tipEl = el
  if (tipTimer) clearTimeout(tipTimer)
  // Short delay so sweeping the pointer across the UI doesn't flicker tooltips.
  tipTimer = setTimeout(() => {
    if (!tipEl || !tipEl.isConnected) return
    const r = tipEl.getBoundingClientRect()
    let place, style

    if (inSidebar || tipEl.hasAttribute('data-tip-right')) {
      place = 'right'
      style = { top: r.top + r.height / 2 + 'px', left: r.right + 14 + 'px' }
    } else if (r.left + r.width / 2 < 150) {
      place = 'bottom-start'
      style = {
        top: r.bottom + 12 + 'px',
        left: Math.max(8, r.left) + 'px',
        '--arrow-x': Math.max(14, r.width / 2) + 'px',
      }
    } else if (r.left + r.width / 2 > window.innerWidth - 150) {
      place = 'bottom-end'
      style = {
        top: r.bottom + 12 + 'px',
        right: Math.max(8, window.innerWidth - r.right) + 'px',
        '--arrow-x': Math.max(14, r.width / 2) + 'px',
      }
    } else {
      place = 'bottom'
      style = { top: r.bottom + 12 + 'px', left: r.left + r.width / 2 + 'px' }
    }

    tip.value = { show: true, label, desc, icon, initials: initialsTip, current, place, style }
    tipTimer = null
  }, tip.value.show ? 0 : 140)
}

function clearSearch() {
  search.value = ''
  searchInputRef.value?.focus()
}

/* ─── NOTIFICATIONS ───────────────────────────────────── */
const notifOpen      = ref(false)
const notifWrapRef   = ref(null)
const bellBtnRef     = ref(null)

// Where clicking a given notification type should take the user.
// Keyed the same way notifIcon() is — add new types to both together.
const NOTIF_ROUTES = {
  sale:              '/sales-transaction',
  low_stock:         '/products',
  out_of_stock:      '/products',
  supplier_delivery: '/suppliers',
  product_created:   '/products',
}

// low_stock / out_of_stock descriptions embed the product name, e.g.
// "rew has only 9 units left." or "rew is out of stock." — there's no
// dedicated product_id field on the payload, so we pull the name back
// out of the text. Best-effort: won't survive duplicate names or renames.
function extractProductName(n) {
  const desc = n.description || ''
  let m = desc.match(/^(.*?) has (?:only )?\d+ units? left\.?$/i)
  if (m) return m[1].trim()
  m = desc.match(/^(.*?) is out of stock\.?$/i)
  if (m) return m[1].trim()
  return null
}

/** Marks the notification read, closes the dropdown, then navigates
 *  wherever that notification type is relevant.
 *
 *  markRead() is intentionally NOT awaited — it updates the store
 *  instantly, and the store survives navigation.
 *
 *  If the signed-in role can't open the destination, the notification is
 *  still marked read but no navigation happens. */
function goToNotification(n) {
  notificationsStore.markRead(n.id)
  notifOpen.value = false

  const path = NOTIF_ROUTES[n.type]
  if (!path) return
  if (!can(path)) return

  if (n.type === 'low_stock' || n.type === 'out_of_stock') {
    const productName = extractProductName(n)
    router.push({
      path,
      query: {
        stockFilter: 'low',
        highlight: productName || undefined,
      },
    })
  } else if (n.type === 'product_created') {
    router.push({
      path,
      query: {
        highlightId: n.notifiable_id || undefined,
      },
    })
  } else if (n.type === 'sale') {
    router.push({
      path,
      query: {
        highlightSale: n.notifiable_id || undefined,
      },
    })
  } else {
    router.push(path)
  }
}

// low_stock and out_of_stock get DIFFERENT icons as well as different colours.
const notifIcon = (type) => ({
  low_stock: 'fa-solid fa-triangle-exclamation',
  out_of_stock: 'fa-solid fa-circle-xmark',
  sale: 'fa-solid fa-cash-register',
  supplier_delivery: 'fa-solid fa-truck',
  product_created: 'fa-solid fa-box-open',
}[type] || 'fa-solid fa-bell')

function timeAgo(dateStr) {
  const diff = (Date.now() - new Date(dateStr)) / 1000
  if (diff < 60) return 'just now'
  if (diff < 3600) return Math.floor(diff / 60) + 'm ago'
  if (diff < 86400) return Math.floor(diff / 3600) + 'h ago'
  return Math.floor(diff / 86400) + 'd ago'
}

/* ─── LIVE TOASTS → SLIDE TO THE BELL ─────────────────────
   When the poll brings in a notification we haven't seen yet, a compact
   toast drops in at the top center. After TOAST_LIFETIME it slides into the
   bell icon, and the bell rings. Clicking the toast opens what it's about.

   - Hovering / focusing the toast PAUSES the countdown.
   - The first fetch of a session is only "primed" (recorded, no toasts).
   - seenNotifIds / notifPrimed live in the module-level <script> block, so
     navigating between pages never re-toasts anything.
   - Max 3 toasts on screen; extra ones are still in the bell list.
──────────────────────────────────────────────────────────── */
const TOAST_LIFETIME = 2500
const TOAST_FLY_MS   = 320   // must match the .toast--flying transition
const MAX_TOASTS     = 3

const toasts   = ref([])
const bellRing = ref(false)
const toastTimers = new Map()
let ringTimer = null

function prefersReducedMotion() {
  return window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
}

function pushToast(n) {
  while (toasts.value.length >= MAX_TOASTS) removeToast(toasts.value[0].id)

  toasts.value.push({
    id: n.id,
    type: n.type,
    title: n.title,
    desc: n.description,
    notif: n,
    flying: false,
    paused: false,
    remaining: TOAST_LIFETIME,
    startedAt: Date.now(),
    style: {},
  })
  toastTimers.set(n.id, setTimeout(() => flyToast(n.id), TOAST_LIFETIME))
}

function removeToast(id) {
  const timer = toastTimers.get(id)
  if (timer) { clearTimeout(timer); toastTimers.delete(id) }
  toasts.value = toasts.value.filter(t => t.id !== id)
}

/** Hover / focus: stop the countdown and remember how much was left. */
function pauseToast(id) {
  const t = toasts.value.find(x => x.id === id)
  if (!t || t.flying || t.paused) return
  const timer = toastTimers.get(id)
  if (timer) { clearTimeout(timer); toastTimers.delete(id) }
  t.remaining = Math.max(400, t.remaining - (Date.now() - t.startedAt))
  t.paused = true
}

/** Pointer leaves / focus moves away: carry on with whatever time was left. */
function resumeToast(id) {
  const t = toasts.value.find(x => x.id === id)
  if (!t || t.flying || !t.paused) return
  t.paused = false
  t.startedAt = Date.now()
  toastTimers.set(id, setTimeout(() => flyToast(id), t.remaining))
}

function ringBell() {
  bellRing.value = false
  nextTick(() => {
    bellRing.value = true
    if (ringTimer) clearTimeout(ringTimer)
    ringTimer = setTimeout(() => { bellRing.value = false; ringTimer = null }, 700)
  })
}

/** Slides the toast into the bell's centre while fading it out, then
 *  removes it and rings the bell. Falls back to a plain removal if the
 *  bell isn't on screen or the user prefers reduced motion. */
async function flyToast(id) {
  const t = toasts.value.find(x => x.id === id)
  if (!t || t.flying) return

  const timer = toastTimers.get(id)
  if (timer) { clearTimeout(timer); toastTimers.delete(id) }

  const el   = document.querySelector(`[data-toast-id="${id}"]`)
  const bell = bellBtnRef.value
  if (!el || !bell || prefersReducedMotion()) {
    removeToast(id)
    ringBell()
    return
  }

  const a  = el.getBoundingClientRect()
  const b  = bell.getBoundingClientRect()
  const dx = (b.left + b.width  / 2) - (a.left + a.width  / 2)
  const dy = (b.top  + b.height / 2) - (a.top  + a.height / 2)

  t.flying = true
  t.style  = { transform: `translate(${dx}px, ${dy}px) scale(0.15)`, opacity: 0 }

  setTimeout(() => { removeToast(id); ringBell() }, TOAST_FLY_MS)
}

/** Click on a toast: open what it's about (also marks it read). */
function openToast(t) {
  removeToast(t.id)
  goToNotification(t.notif)
}

// Watch the store's list. Anything unread and not seen before = new.
watch(notifications, (list) => {
  if (!notifPrimed) return
  const all   = list || []
  const fresh = all.filter(n => !n.read_at && !seenNotifIds.has(n.id))
  all.forEach(n => seenNotifIds.add(n.id))
  // Oldest first, so the newest ends up on the bottom of the stack.
  fresh.reverse().slice(-MAX_TOASTS).forEach(pushToast)
}, { deep: true })

// Lets any page force an immediate notification refresh instead of
// waiting on the 30s poll — e.g. POS dispatches this after checkout.
function onNotifyRefresh() { notificationsStore.fetchNotifications() }

// Pause background notification polling while the tab isn't visible.
function onVisibilityChange() {
  if (document.hidden) {
    notificationsStore.stopPolling()
  } else {
    notificationsStore.fetchNotifications() // catch up immediately on return
    notificationsStore.startPolling()
  }
}

/* ─── CLICK-OUTSIDE-TO-CLOSE (notif dropdown + account popup) ──── */
function onDocumentClick(e) {
  if (notifOpen.value && notifWrapRef.value && !notifWrapRef.value.contains(e.target)) {
    notifOpen.value = false
  }
  if (userMenuOpen.value) {
    const insideTrigger = userMiniRef.value?.contains(e.target)
    const insidePopup    = userPopupRef.value?.contains(e.target)
    if (!insideTrigger && !insidePopup) {
      userMenuOpen.value = false
    }
  }
}

onMounted(async () => {
  /* Init theme before anything renders */
  initDarkMode()

  // Start the "Go to POS" button's auto-dock countdown for this page.
  if (!isPosPage.value) schedulePosFabDock()

  // Interceptors respect a per-request `skipLoading` flag so silent
  // background calls (notification polling, read receipts) don't flash the bar.
  reqI = api.interceptors.request.use(
    c => { if (!c.skipLoading) startLoading(); return c },
    e => { if (!e?.config?.skipLoading) stopLoading(); return Promise.reject(e) }
  )
  resI = api.interceptors.response.use(
    r => { if (!r.config?.skipLoading) stopLoading(); return r },
    e => { if (!e?.config?.skipLoading) stopLoading(); return Promise.reject(e) }
  )

  window.addEventListener('resize', onWindowResize)
  window.addEventListener('keydown', onGlobalKeydown)
  window.addEventListener('online', onOnline)
  window.addEventListener('offline', onOffline)
  document.addEventListener('click', onDocumentClick)

  // Auth check + first notifications fetch run in parallel — they're independent.
  await Promise.allSettled([
    authStore.checkAuth(),
    notificationsStore.fetchNotifications(),
  ])

  initializing.value = false // first check settled either way — drop the blocking overlay

  if (!authenticated.value) {
    router.push('/login')
    return // no point starting notif polling if we're bouncing to login
  }

  // Record everything that already exists so only notifications that arrive
  // AFTER this point produce a toast.
  if (!notifPrimed) {
    ;(notifications.value || []).forEach(n => seenNotifIds.add(n.id))
    notifPrimed = true
  }

  notificationsStore.startPolling()
  document.addEventListener('visibilitychange', onVisibilityChange)
  window.addEventListener('notifications:refresh', onNotifyRefresh)
})

onBeforeUnmount(() => {
  if (reqI !== null) api.interceptors.request.eject(reqI)
  if (resI !== null) api.interceptors.response.eject(resI)
  if (showTimer) clearTimeout(showTimer)
  if (hideTimer) clearTimeout(hideTimer)
  if (ringTimer) clearTimeout(ringTimer)
  clearInterval(clockTimer)
  toastTimers.forEach(timer => clearTimeout(timer))
  toastTimers.clear()
  clearPosFabTimer()
  if (tipTimer) clearTimeout(tipTimer)
  // Polling is NOT stopped here — it belongs to notificationsStore (a singleton).
  document.removeEventListener('visibilitychange', onVisibilityChange)
  document.removeEventListener('click', onDocumentClick)
  window.removeEventListener('scroll', onScrollOrResizeUserMenu, true)
  window.removeEventListener('resize', onScrollOrResizeUserMenu)
  window.removeEventListener('resize', onWindowResize)
  window.removeEventListener('keydown', onGlobalKeydown)
  window.removeEventListener('online', onOnline)
  window.removeEventListener('offline', onOffline)
  window.removeEventListener('notifications:refresh', onNotifyRefresh)
})

const goToProducts = () => {
  if (!can('/products') || !search.value.trim()) return
  router.push({ path: '/products', query: { search: search.value } })
}

watch(search, val => {
  if (!route.path.startsWith('/products')) return
  router.replace({ query: { ...route.query, search: val || undefined } })
})

const confirmLogout = async () => {
  loggingOut.value = true
  try { await api.post('/api/logout') }
  catch (err) { console.error('Logout error:', err) }
  finally {
    loggingOut.value = false
    showLogoutModal.value = false
    userMenuOpen.value = false
    // Next sign-in starts fresh: no stale "seen" ids, no leftover toasts.
    seenNotifIds.clear()
    notifPrimed = false
    toastTimers.forEach(timer => clearTimeout(timer))
    toastTimers.clear()
    toasts.value = []
    router.push('/login')
  }
}
</script>

<style scoped>
/* ─── SHELL ───────────────────────────────────────────── */
.app-shell {
  /* Sidebar palette: follows the light / dark theme surface. Orange is
     only used for the active page, so the panel itself stays neutral. */
  --nb-top: var(--c-surface);
  --nb-bottom: var(--c-surface);
  --nb-text: var(--c-text-secondary);
  --nb-text-strong: var(--c-text-primary);
  --nb-line: var(--c-border);
  --nb-hover: var(--c-surface-raised);
  --nb-active: var(--brand);
  --nb-active-text: #fff;

  display: flex;
  width: 100%;
  height: 100vh;
  overflow: hidden;
  background: var(--c-bg);
  font-family: 'Inter', system-ui, sans-serif;
  color: var(--c-text-primary);
  position: relative;
  -webkit-font-smoothing: antialiased;
}

/* Skip link — invisible until focused with the keyboard */
.skip-link {
  position: fixed;
  top: 10px; left: 10px;
  z-index: 10001;
  padding: 8px 14px;
  border-radius: 8px;
  background: var(--brand);
  color: #fff;
  font-size: 13px; font-weight: 600;
  text-decoration: none;
  transform: translateY(-160%);
  transition: transform .18s ease;
}
.skip-link:focus { transform: translateY(0); }

/* Visible keyboard focus everywhere that's interactive in the shell */
.icon-btn:focus-visible,
.profile-btn:focus-visible,
.pos-fab:focus-visible,
.search-clear:focus-visible,
.notif-mark-all:focus-visible,
.notif-item:focus-visible,
.btn-ghost:focus-visible,
.btn-danger:focus-visible,
.sidebar-brand:focus-visible,
.toast:focus-visible,
.toast-close:focus-visible {
  outline: 2px solid var(--brand);
  outline-offset: 2px;
}

/* ═══════════════════════════════════════════════════════
   LOADING OVERLAY
════════════════════════════════════════════════════════ */
.loading-overlay {
  position: fixed;
  inset: 0;
  z-index: 9998;
  background: var(--c-overlay-blur);
  backdrop-filter: blur(8px);
  -webkit-backdrop-filter: blur(8px);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 18px;
}
.loading-bar {
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 3px;
  background: var(--brand-ring);
  overflow: hidden;
}
.loading-bar-fill {
  height: 100%;
  width: 42%;
  background: linear-gradient(90deg, var(--brand), #fdba74, var(--brand));
  border-radius: 0 3px 3px 0;
  animation: bar-slide 1.5s ease-in-out infinite;
}
@keyframes bar-slide {
  0%   { transform: translateX(-130%); }
  65%  { transform: translateX(280%); }
  100% { transform: translateX(280%); }
}
.loading-logo {
  width: 56px; height: 56px;
  object-fit: contain;
  animation: logo-pulse 1.8s ease-in-out infinite;
  border: solid rgb(255, 255, 255) 1px; border-radius: 50px;
}
@keyframes logo-pulse {
  0%, 100% { opacity: 1;    transform: scale(1); }
  50%       { opacity: 0.6; transform: scale(0.93); }
}
.loading-dots { display: flex; gap: 7px; align-items: center; }
.dot {
  width: 7px; height: 7px;
  border-radius: 50%;
  background: var(--brand);
  animation: dot-bounce 1.2s ease-in-out infinite;
  animation-delay: calc(var(--i) * 0.18s);
}
@keyframes dot-bounce {
  0%, 80%, 100% { transform: translateY(0);    opacity: 0.4; }
  40%           { transform: translateY(-8px); opacity: 1; }
}
.loading-text {
  font-size: 12px; font-weight: 500;
  color: var(--c-text-faint);
  letter-spacing: 0.04em;
}
.loader-fade-enter-active { transition: opacity .18s ease; }
.loader-fade-leave-active { transition: opacity .30s ease; }
.loader-fade-enter-from, .loader-fade-leave-to { opacity: 0; }

/* SLIM TOP PROGRESS BAR — non-blocking busy indicator */
.top-progress-bar {
  position: fixed;
  top: 0; left: 0; right: 0;
  height: 3px;
  z-index: 10000;
  pointer-events: none;
  background: var(--brand-ring);
  overflow: hidden;
}
.top-progress-fill {
  height: 100%;
  width: 42%;
  background: linear-gradient(90deg, var(--brand), #fdba74, var(--brand));
  border-radius: 0 3px 3px 0;
  animation: bar-slide 1.1s ease-in-out infinite;
}
.topbar-fade-enter-active { transition: opacity .12s ease; }
.topbar-fade-leave-active { transition: opacity .18s ease; }
.topbar-fade-enter-from, .topbar-fade-leave-to { opacity: 0; }

/* MOBILE SIDEBAR BACKDROP */
.mobile-backdrop {
  position: fixed;
  inset: 0;
  z-index: 480;
  background: var(--c-overlay);
  backdrop-filter: blur(2px);
  -webkit-backdrop-filter: blur(2px);
}

/* ═══════════════════════════════════════════════════════
   SIDEBAR
════════════════════════════════════════════════════════ */
.sidebar {
  /* Inside the sidebar, NavLink / SidebarDropdown read these tokens, so
     their hover, open and active chips use the brand orange. */
  --c-accent: var(--brand);
  --c-accent-soft: var(--brand-soft);
  --c-accent-border: var(--brand-border);

  width: var(--sw, 72px);
  height: 100vh;
  background: var(--c-surface);
  border-right: 1px solid var(--c-border);
  color: var(--nb-text);
  display: flex;
  flex-direction: column;
  overflow: hidden;
  flex-shrink: 0;
  z-index: 50;
  will-change: width;
  transition:
    width 0.3s cubic-bezier(.22, 1, .36, 1),
    transform 0.28s cubic-bezier(.22, 1, .36, 1);
}

/* Below the mobile breakpoint the sidebar becomes a full-height off-canvas drawer. */
.sidebar--mobile {
  position: fixed;
  top: 0;
  left: 0;
  width: var(--sw-open, 240px) !important;
  min-width: var(--sw-open, 240px) !important;
  transform: translateX(-100%);
  box-shadow: var(--c-shadow-xl);
  z-index: 500;
  will-change: transform;
}
.sidebar--mobile.sidebar--open {
  transform: translateX(0);
}

/* Brand block — the logo stays put; the name fades in as the sidebar opens.
   Height matches the top bar (64px) so the two line up. */
.sidebar-brand {
  display: flex; align-items: center; gap: 12px;
  height: 64px; min-height: 64px; padding: 0 17px;
  text-decoration: none; overflow: hidden; white-space: nowrap; flex-shrink: 0;
  border-bottom: 1px solid var(--nb-line);
}
.brand-logo { width: 36px; height: 36px; object-fit: contain; border: solid var(--c-border) 1px; border-radius: 50%; flex-shrink: 0; background: #fff; }
.brand-text { display: flex; flex-direction: column; line-height: 1.15; opacity: 0; transition: opacity .1s ease; }
.sidebar-brand--open .brand-text { opacity: 1; transition: opacity .2s ease .1s; }
.brand-name { font-size: 16px; font-weight: 800; color: var(--nb-text-strong); letter-spacing: -.01em; }
.brand-sub  { font-size: 11.5px; color: var(--c-text-faint); margin-top: 2px; font-weight: 500; }

.sidebar-nav {
  flex: 1; padding: 16px 12px;
  overflow-y: auto; overflow-x: hidden;
  display: flex; flex-direction: column; gap: 4px;
  scrollbar-width: none;
}
.sidebar-nav::-webkit-scrollbar { display: none; }

/* Never let nav items squash. NavLink has overflow:hidden, which lets a flex
   child shrink below its content height when the window is short, so the
   Dashboard pill turned into a thin strip. Keep full height and let the
   nav scroll instead. */
.sidebar-nav :deep(.nav-link-inner),
.sidebar-nav :deep(.dropdown-wrap) {
  flex-shrink: 0;
}

/* ═══════════════════════════════════════════════════════
   NAV ITEM STYLES (neutral sidebar)
   NavLink / SidebarDropdown are child components, so their inner elements
   are reached with :deep(). The !important flags make sure the child's
   own theme colours never win on the sidebar background.

   NavLink uses <router-link custom>, which never adds the
   .router-link-active classes, so the active state is read from
   NavLink's own `.is-active` class (and `.menu-item` for dropdown items).

   • Top-level page link   → solid orange pill when active (prefix match,
                             so /suppliers/12 still highlights Suppliers)
   • Dropdown item         → soft orange tint when active (EXACT match, so
                             "Product List" isn't active on /products/create)
   • Dropdown header       → soft orange tint when open or when any child
                             page is the current one
════════════════════════════════════════════════════════ */
.sidebar-nav :deep(a),
.sidebar-nav :deep(button) {
  white-space: nowrap;
  min-width: 0;
  color: var(--nb-text) !important;
  border-radius: 12px;
  font-weight: 600;
  transition: background-color .18s ease, color .18s ease, box-shadow .18s ease;
}
.sidebar-nav :deep(a i),
.sidebar-nav :deep(a span),
.sidebar-nav :deep(button i),
.sidebar-nav :deep(button span) {
  color: inherit !important;
}
.sidebar-nav :deep(a:hover),
.sidebar-nav :deep(button:hover) {
  background: var(--nb-hover) !important;
  color: var(--nb-text-strong) !important;
}

/* Hover / open icon chips: soft orange */
.sidebar-nav :deep(a:hover .nav-icon-wrap),
.sidebar-nav :deep(.dropdown-trigger:hover .nav-icon-wrap),
.sidebar-nav :deep(.dropdown-trigger.is-open .nav-icon-wrap) {
  background: var(--brand-soft) !important;
}

/* Dropdown HEADER (Inventory / Sales): open, or contains the current page */
.sidebar-nav :deep(.dropdown-trigger.is-open),
.sidebar-nav :deep(.nav-group--active > button) {
  background: var(--brand-soft) !important;
  color: var(--brand) !important;
  font-weight: 700;
}

/* Dropdown ITEM (exact match): soft orange tint */
.sidebar-nav :deep(a.menu-item.is-active),
.sidebar-nav :deep(a.menu-item.is-active:hover) {
  background: var(--brand-soft) !important;
  color: var(--brand) !important;
  font-weight: 700;
  box-shadow: none;
}

/* FIX: the active dropdown item's icon chip used to be solid orange while the
   icon inherited the same orange (via `color: inherit !important` above), so
   the icon was invisible until hover swapped the chip to a soft tint.
   Now the chip is a solid brand square with a WHITE icon — always visible,
   hovered or not. Specificity is higher than the generic hover rule, so
   hovering the active item keeps it readable too. */
.sidebar-nav :deep(a.menu-item.is-active .nav-icon-wrap),
.sidebar-nav :deep(a.menu-item.is-active:hover .nav-icon-wrap) {
  background: var(--brand) !important;
  color: #fff !important;
  box-shadow: 0 2px 6px -1px rgba(234, 88, 12, .45);
}
.sidebar-nav :deep(a.menu-item.is-active .nav-icon-wrap *),
.sidebar-nav :deep(a.menu-item.is-active:hover .nav-icon-wrap *),
.sidebar-nav :deep(a.menu-item.is-active .nav-icon),
.sidebar-nav :deep(a.menu-item.is-active:hover .nav-icon) {
  color: #fff !important;
  fill: #fff !important;
}
/* Dark theme: --brand is a lighter orange, so use dark ink for contrast. */
html[data-theme="dark"] .sidebar-nav :deep(a.menu-item.is-active .nav-icon-wrap *),
html[data-theme="dark"] .sidebar-nav :deep(a.menu-item.is-active:hover .nav-icon-wrap *),
html[data-theme="dark"] .sidebar-nav :deep(a.menu-item.is-active .nav-icon),
html[data-theme="dark"] .sidebar-nav :deep(a.menu-item.is-active:hover .nav-icon) {
  color: #1c1917 !important;
  fill: #1c1917 !important;
}

/* Top-level page link: solid orange pill */
.sidebar-nav :deep(a.is-active:not(.menu-item)),
.sidebar-nav :deep(a.is-active:not(.menu-item):hover) {
  background: var(--nb-active) !important;
  color: var(--nb-active-text) !important;
  font-weight: 700;
  box-shadow: 0 2px 6px rgba(194, 65, 12, .28);
}
.sidebar-nav :deep(a.is-active:not(.menu-item) .nav-icon-wrap) {
  background: rgba(255, 255, 255, .22) !important;
}
.sidebar-nav :deep(a.is-active:not(.menu-item) .nav-icon) { color: #fff !important; }
.sidebar-nav :deep(.nav-active-pip) { background: #fff; }

/* The old left accent bar is gone — the solid pill carries the state. */
.sidebar-nav :deep(a)::after { display: none; }

/* Divider between nav groups */
.nav-divider {
  height: 1px;
  background: var(--nb-line);
  margin: 10px 6px;
  flex-shrink: 0;
}

/* ─── FOOTER: copyright ───────────────────────────────── */
.sidebar-footer {
  padding: 12px 12px 14px;
  flex-shrink: 0;
  border-top: 1px solid var(--nb-line);
}
.sidebar-copy { margin: 0; text-align: center; font-size: 11.5px; color: var(--c-text-faint); white-space: nowrap; overflow: hidden; }
.sidebar-copy--mini { font-size: 10.5px; }

/* ─── SIDEBAR EDGE TOGGLE ─────────────────────────────────
   Centered on the sidebar's right border (left = sidebar width − half the
   button). Uses the same easing/duration as the sidebar width so it glides
   along with it. Chevron points right when collapsed, left when open. */
.sidebar-toggle {
  position: fixed;
  top: 19px;
  left: calc(var(--sw, 72px) - 13px);
  z-index: 55;
  width: 26px; height: 26px;
  display: flex; align-items: center; justify-content: center;
  padding: 0;
  border: 1px solid var(--c-border-strong);
  border-radius: 50%;
  background: var(--c-surface);
  color: var(--c-text-secondary);
  font-size: 10px;
  cursor: pointer;
  box-shadow: 0 2px 6px rgba(16, 24, 40, .12);
  transition:
    left .3s cubic-bezier(.22, 1, .36, 1),
    background-color .18s ease, border-color .18s ease,
    color .18s ease, box-shadow .18s ease;
}
.sidebar-toggle i { transition: transform .3s cubic-bezier(.22, 1, .36, 1); }
.sidebar-toggle--open i { transform: rotate(180deg); }
.sidebar-toggle:hover {
  background: var(--brand);
  border-color: var(--brand);
  color: #fff;
  box-shadow: 0 4px 10px -2px rgba(234, 88, 12, .45);
}
.sidebar-toggle:focus-visible { outline: 2px solid var(--brand); outline-offset: 2px; }

/* ─── MAIN COLUMN ─────────────────────────────────────── */
.main-column { flex: 1; display: flex; flex-direction: column; height: 100vh; overflow: hidden; min-width: 0; }

/* ─── TOP BAR ─────────────────────────────────────────── */
.topbar {
  height: 64px; min-height: 64px;
  background: var(--c-bg);
  display: flex; align-items: center; gap: 14px;
  padding: 0 28px;
  z-index: 40; flex-shrink: 0;
  position: relative;
  transition: background-color 0.22s ease, box-shadow 0.22s ease;
}
.topbar--scrolled {
  background: var(--c-surface);
  box-shadow: 0 1px 0 var(--c-border), 0 8px 16px -12px rgba(16,24,40,.18);
}

/* ─── SEARCH ──────────────────────────────────────────── */
/* flex-basis 620px, may shrink on narrow screens, never grows — the date
   area takes all the leftover space instead. */
.search-wrap { flex: 0 1 620px; min-width: 0; position: relative; }
.search-icon { position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--brand); font-size: 14px; pointer-events: none; transition: color .18s ease; }
.search-input {
  width: 100%; height: 42px;
  border: 1px solid var(--c-border);
  border-radius: 12px;
  padding: 0 80px 0 42px;
  font-size: 13.5px;
  color: var(--c-text-primary);
  background: var(--c-surface);
  box-shadow: 0 1px 2px rgba(16,24,40,.04), 0 6px 16px -10px rgba(16,24,40,.12);
  outline: none;
  transition: border-color .18s ease, box-shadow .18s ease, background-color 0.22s ease, color 0.22s ease;
  font-family: inherit;
  -webkit-appearance: none;
  appearance: none;
}
.search-input::-webkit-search-cancel-button { -webkit-appearance: none; display: none; }
.search-input:hover { border-color: var(--c-border-strong); }
.search-input:focus { border-color: var(--brand); box-shadow: 0 0 0 4px var(--brand-ring); }
.search-input::placeholder { color: var(--c-text-placeholder); }
.search-kbd {
  position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
  font-size: 11px; font-weight: 600;
  color: var(--c-text-faint);
  background: var(--c-surface-sunken);
  border: 1px solid var(--c-border-strong);
  border-radius: 7px;
  padding: 0 8px;
  line-height: 22px;
  white-space: nowrap;
  pointer-events: none;
  font-family: inherit;
}
.search-clear {
  position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
  width: 26px; height: 26px;
  display: flex; align-items: center; justify-content: center;
  border: none; border-radius: 8px;
  background: transparent;
  color: var(--c-text-faint);
  font-size: 12px; cursor: pointer;
  transition: background-color .15s ease, color .15s ease;
}
.search-clear:hover { background: var(--c-border); color: var(--c-text-primary); }

/* ─── TOPBAR DATE ─────────────────────────────────────────
   Fills the free space between the search bar and the bell and centers
   the date pill inside it. */
.topbar-date-wrap {
  flex: 1 1 0;
  min-width: 0;
  display: flex;
  align-items: center;
  justify-content: center;
}
.topbar-date {
  display: inline-flex; align-items: center; gap: 8px;
  height: 36px; padding: 0 14px;
  border-radius: 10px;
  font-size: 12.5px; font-weight: 600;
  color: var(--c-text-secondary);
  background: var(--c-surface);
  border: 1px solid var(--c-border);
  white-space: nowrap;
  cursor: default;
  user-select: none;
  transition: background-color 0.22s ease, border-color 0.22s ease, color 0.22s ease;
}
.topbar-date i { color: var(--brand); font-size: 13px; }
.topbar-date-short { display: none; }
.topbar-date-sep {
  width: 1px; height: 16px;
  margin: 0 4px;
  background: var(--c-border-strong);
}
.topbar-time {
  font-variant-numeric: tabular-nums; /* digits don't jitter as they change */
  min-width: 62px;
}

/* ─── TOPBAR ACTIONS ──────────────────────────────────── */
.topbar-actions { display: flex; align-items: center; gap: 8px; flex-shrink: 0; margin-left: auto; }

.status-chip {
  display: inline-flex; align-items: center; gap: 6px;
  height: 28px; padding: 0 10px;
  border-radius: 999px;
  font-size: 12px; font-weight: 600;
  white-space: nowrap;
}
.status-chip--offline {
  background: var(--c-danger-soft);
  color: var(--c-danger);
}

.icon-btn {
  width: 40px; height: 40px;
  border: 1px solid var(--c-border);
  border-radius: 12px;
  background: var(--c-surface);
  color: var(--c-text-secondary);
  font-size: 15px; cursor: pointer;
  display: flex; align-items: center; justify-content: center;
  transition: background-color 0.18s ease, border-color 0.18s ease, color 0.18s ease, box-shadow 0.18s ease;
  position: relative;
  flex-shrink: 0;
  /* overflow stays visible — the notif-badge sits half outside the button's box on purpose. */
}
.icon-btn--bare { border-color: transparent; background: transparent; font-size: 18px; }
.icon-btn:hover,
.icon-btn--active { background: var(--brand-soft); border-color: var(--brand-border); color: var(--brand); }
.icon-btn--active { box-shadow: 0 0 0 3px var(--brand-ring); }

/* Bell rings when a toast lands in it. */
.bell-ring { animation: bell-ring .7s ease-in-out; transform-origin: 50% 8%; }
@keyframes bell-ring {
  0%   { transform: rotate(0); }
  15%  { transform: rotate(20deg); }
  30%  { transform: rotate(-17deg); }
  45%  { transform: rotate(13deg); }
  60%  { transform: rotate(-9deg); }
  75%  { transform: rotate(4deg); }
  100% { transform: rotate(0); }
}

/* Notification count badge — a number (capped at "9+"). */
.notif-badge {
  position: absolute;
  top: -2px; right: -3px;
  min-width: 19px; height: 19px;
  padding: 0 5px;
  display: flex; align-items: center; justify-content: center;
  background: #e11d48;
  color: #fff;
  font-size: 10.5px; font-weight: 700;
  line-height: 1;
  border-radius: 999px;
  border: 2px solid var(--c-bg);
  font-variant-numeric: tabular-nums;
}
.notif-badge--pop { animation: badge-pop .4s cubic-bezier(.3,1.6,.5,1); }
@keyframes badge-pop {
  0%   { transform: scale(1); }
  40%  { transform: scale(1.4); }
  100% { transform: scale(1); }
}

/* ─── PROFILE BUTTON (topbar, far right) ──────────────── */
.profile-btn {
  display: flex; align-items: center; gap: 8px;
  padding: 3px;
  border: 1px solid transparent; border-radius: 50%;
  background: transparent;
  cursor: pointer;
  font-family: inherit;
  color: var(--c-text-muted);
  flex-shrink: 0;
  transition: background-color .18s ease, border-color .18s ease, box-shadow .18s ease;
}
.profile-btn:hover { background: var(--c-surface); border-color: var(--c-border); }
.profile-btn--open { background: var(--c-surface); border-color: var(--brand-border); box-shadow: 0 0 0 3px var(--brand-ring); }

.user-avatar-wrap  { position: relative; flex-shrink: 0; display: block; }
.user-avatar-sm    { width: 34px; height: 34px; border-radius: 50%; display: flex; }
.user-status-dot   { position: absolute; bottom: -1px; right: -1px; width: 10px; height: 10px; background: var(--c-online); border-radius: 50%; border: 2px solid var(--c-bg); transition: background-color .2s ease; }
.user-status-dot--offline { background: var(--c-text-faint); }

/* Standard user avatar (head + shoulders silhouette) — shared by the
   topbar button and the teleported popup */
.user-avatar-vector {
  display: flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(145deg, #fb923c 0%, #ea580c 55%, #9a3412 100%);
  overflow: hidden;
  box-shadow: inset 0 0 0 1px rgba(255,255,255,0.22), 0 1px 2px rgba(16,24,40,.18);
}
.avatar-svg { width: 100%; height: 100%; display: block; }

/* ─── NOTIFICATIONS ───────────────────────────────────── */
.notif-wrap { position: relative; }

.notif-menu {
  position: absolute; right: 0; top: calc(100% + 12px);
  width: 380px; max-width: calc(100vw - 24px); max-height: 480px;
  display: flex; flex-direction: column;
  background: var(--c-surface-overlay);
  border: 1px solid var(--c-border);
  border-radius: 16px;
  box-shadow: var(--c-shadow-lg);
  z-index: 200; padding: 6px;
  transition: background-color 0.22s ease, border-color 0.22s ease;
}

.notif-menu-header {
  display: flex; align-items: center; justify-content: space-between;
  gap: 10px;
  padding: 10px 10px 10px;
  flex-shrink: 0;
}
.notif-menu-heading { display: flex; align-items: center; gap: 8px; }
.notif-menu-title { font-size: 14px; font-weight: 700; color: var(--c-text-primary); }
.notif-count {
  font-size: 11.5px; font-weight: 600;
  color: var(--brand);
  background: var(--brand-soft);
  padding: 2px 8px;
  border-radius: 999px;
}
.notif-mark-all {
  background: none; border: none; cursor: pointer; font-family: inherit;
  font-size: 12px; font-weight: 600; color: var(--brand);
  padding: 4px 8px; border-radius: 6px;
  transition: background-color .15s ease;
}
.notif-mark-all:hover { background: var(--brand-soft); }

.notif-list {
  list-style: none; margin: 4px 0 0; padding: 0 2px 0 0;
  overflow-y: auto; display: flex; flex-direction: column; gap: 2px;
  overscroll-behavior: contain;
  scrollbar-width: thin;
  scrollbar-color: var(--c-border-strong) transparent;
}

.notif-item {
  display: flex; align-items: flex-start; gap: 12px;
  padding: 10px; border-radius: 10px; cursor: pointer; position: relative;
  transition: background-color .15s ease;
}
.notif-item:not(.notif-item--unread):hover { background: var(--c-surface-raised); }
.notif-item--unread { background: var(--brand-soft) !important; }
.notif-item--unread:hover { background: var(--brand-soft-hover) !important; }

.notif-item-icon {
  width: 34px; height: 34px; border-radius: 9px; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center;
  font-size: 13px;
  background: var(--c-surface-sunken); color: var(--c-text-muted);
}

/* ── STOCK ALERT COLOURS ───────────────────────────────
   With orange as the brand, LOW STOCK moves to a golden yellow so it stays
   distinct from brand orange. OUT OF STOCK stays red (it's gone).
   Fixed hex values so the two never collapse into one colour. */
.notif-item-icon--low_stock          { background: rgba(202,138,4,0.16);  color: #a16207; }
.notif-item-icon--out_of_stock       { background: var(--c-danger-soft);  color: var(--c-danger); }
html[data-theme="dark"] .notif-item-icon--low_stock { background: rgba(250,204,21,0.18); color: #facc15; }

.notif-item-title--low_stock         { color: #854d0e; }
.notif-item-title--out_of_stock      { color: var(--c-danger); }
html[data-theme="dark"] .notif-item-title--low_stock { color: #fde047; }

.notif-item-dot--low_stock           { background: #ca8a04; }
.notif-item-dot--out_of_stock        { background: var(--c-danger); }
html[data-theme="dark"] .notif-item-dot--low_stock { background: #facc15; }

.notif-item-icon--sale               { background: var(--brand-soft);   color: var(--brand); }
.notif-item-icon--supplier_delivery  { background: rgba(37,99,235,0.12); color: #2563eb; }
html[data-theme="dark"] .notif-item-icon--supplier_delivery { background: rgba(96,165,250,0.18); color: #93c5fd; }
.notif-item-icon--product_created    { background: rgba(16,185,129,0.12); color: #10b981; }
html[data-theme="dark"] .notif-item-icon--product_created { background: rgba(16,185,129,0.18); color: #4ADE80; }

.notif-item-body { flex: 1; min-width: 0; }
.notif-item-title { font-size: 13px; font-weight: 600; color: var(--c-text-primary); line-height: 1.35; }
.notif-item-desc  { font-size: 12.5px; color: var(--c-text-muted); margin-top: 2px; line-height: 1.45; }
.notif-item-time  { font-size: 11.5px; color: var(--c-text-faint); margin-top: 4px; font-weight: 500; }

.notif-item-dot {
  width: 8px; height: 8px; border-radius: 50%; background: var(--brand);
  flex-shrink: 0; margin-top: 6px;
}

.notif-empty {
  display: flex; flex-direction: column; align-items: center; justify-content: center;
  padding: 36px 20px; color: var(--c-text-faint); gap: 6px; text-align: center;
}
.notif-empty i { font-size: 24px; margin-bottom: 4px; }
.notif-empty p { font-size: 13.5px; font-weight: 600; color: var(--c-text-secondary); }
.notif-empty span { font-size: 12.5px; line-height: 1.5; max-width: 220px; }

.pmenu-divider { height: 1px; background: var(--c-border); margin: 2px 0; }

.pmenu-item {
  display: flex; align-items: center; gap: 10px;
  padding: 8px 10px; font-size: 13.5px;
  color: var(--c-text-secondary);
  border-radius: 8px; text-decoration: none;
  background: none; border: none; width: 100%;
  cursor: pointer; font-family: inherit; font-weight: 500;
  transition: background-color 0.15s ease, color 0.15s ease;
}
.pmenu-item:hover { background: var(--c-surface-raised); color: var(--c-text-primary); }

.pmenu-icon-wrap {
  width: 28px; height: 28px; border-radius: 7px;
  background: var(--c-surface-sunken);
  display: flex; align-items: center; justify-content: center;
  font-size: 12px; color: var(--c-text-muted);
  flex-shrink: 0;
  transition: background-color 0.15s ease, color 0.15s ease;
}
.pmenu-item:hover .pmenu-icon-wrap { background: var(--c-border); color: var(--c-text-secondary); }

.pmenu-icon-wrap--danger { background: var(--c-danger-soft); color: var(--c-danger); }
.pmenu-item--danger      { color: var(--c-danger); }
.pmenu-item--danger:hover { background: var(--c-danger-soft); color: var(--c-danger); }
.pmenu-item--danger:hover .pmenu-icon-wrap--danger { background: var(--c-danger-soft-h); }

/* ═══════════════════════════════════════════════════════
   LIVE TOASTS — compact card at the very top center.
   Drops in, waits briefly, then slides smoothly into the bell.
   Each type has its own accent; no timer line. Hover/focus pauses.
════════════════════════════════════════════════════════ */
.toast-stack {
  position: fixed;
  top: calc(env(safe-area-inset-top, 0px) + 10px);
  left: 50%;
  transform: translateX(-50%);
  z-index: 9000;
  width: 300px;
  max-width: calc(100vw - 24px);
  display: flex;
  flex-direction: column;
  gap: 6px;
  pointer-events: none;
}

.toast {
  --t-accent: var(--brand);
  --t-title:  var(--c-text-primary);

  pointer-events: auto;
  position: relative;
  overflow: hidden;
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 8px 8px 8px 8px;
  background: var(--c-surface-overlay);
  background: color-mix(in srgb, var(--t-accent) 9%, var(--c-surface-overlay));
  border: 1px solid var(--c-border-strong);
  border: 1px solid color-mix(in srgb, var(--t-accent) 28%, var(--c-border));
  border-radius: 12px;
  box-shadow:
    0 10px 24px -8px rgba(16,24,40,.26),
    0 2px 5px rgba(16,24,40,.10);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  cursor: pointer;
  transform-origin: center;
  transition: box-shadow .18s ease;
  /* "backwards": once the entrance ends, the inline slide-to-bell transform can take over. */
  animation: toast-in .26s cubic-bezier(.2,.8,.25,1) backwards;
}
.toast:hover { box-shadow: 0 14px 30px -8px rgba(16,24,40,.32), 0 3px 8px rgba(16,24,40,.12); }

.toast--sale              { --t-accent: var(--brand); }
.toast--low_stock         { --t-accent: #ca8a04; --t-title: #854d0e; }
.toast--out_of_stock      { --t-accent: var(--c-danger); --t-title: var(--c-danger); }
.toast--product_created   { --t-accent: #059669; --t-title: #047857; }
.toast--supplier_delivery { --t-accent: #2563eb; --t-title: #1d4ed8; }
html[data-theme="dark"] .toast--low_stock         { --t-accent: #eab308; --t-title: #fde047; }
html[data-theme="dark"] .toast--product_created   { --t-accent: #34d399; --t-title: #6ee7b7; }
html[data-theme="dark"] .toast--supplier_delivery { --t-accent: #60a5fa; --t-title: #93c5fd; }

@keyframes toast-in {
  from { opacity: 0; transform: translateY(-16px) scale(.96); }
  to   { opacity: 1; transform: translateY(0)     scale(1); }
}

/* Sliding to the bell: transform + opacity are set inline from JS.
   Duration must match TOAST_FLY_MS in the script. */
.toast--flying {
  pointer-events: none;
  transition:
    transform .32s cubic-bezier(.4,0,.2,1),
    opacity   .32s ease;
}

.toast-icon {
  width: 28px; height: 28px; border-radius: 8px; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center;
  font-size: 12px;
  background: var(--t-accent);
  color: #fff;
}
.toast-body  { flex: 1; min-width: 0; }
.toast-title {
  font-size: 12.5px; font-weight: 700; line-height: 1.3;
  color: var(--t-title);
  letter-spacing: -.005em;
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.toast-desc  {
  font-size: 11.5px; color: var(--c-text-secondary); margin-top: 1px; line-height: 1.35;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.toast-close {
  width: 22px; height: 22px; flex-shrink: 0;
  align-self: flex-start;
  display: flex; align-items: center; justify-content: center;
  border: none; border-radius: 6px;
  background: transparent;
  color: var(--c-text-faint);
  font-size: 11px; cursor: pointer;
  transition: background-color .15s ease, color .15s ease;
}
.toast-close:hover { background: color-mix(in srgb, var(--t-accent) 14%, transparent); color: var(--c-text-primary); }

/* ─── PAGE CONTENT ────────────────────────────────────── */
.page-content {
  flex: 1; overflow-y: auto; overflow-x: hidden;
  padding: 4px 28px 40px;
  background: var(--c-bg);
  transition: background-color 0.22s ease;
  scrollbar-width: thin;
  scrollbar-color: var(--c-border-strong) transparent;
  outline: none;
}
.page-content::-webkit-scrollbar { width: 10px; }
.page-content::-webkit-scrollbar-track { background: transparent; }
.page-content::-webkit-scrollbar-thumb {
  background: var(--c-border-strong);
  border-radius: 999px;
  border: 3px solid transparent;
  background-clip: content-box;
}
.page-content::-webkit-scrollbar-thumb:hover { background: var(--c-text-faint); background-clip: content-box; }
.content-inner { max-width: 1600px; width: 100%; margin: 0 auto; }

/* ─── GLOBAL FLOATING "GO TO POS" BUTTON ──────────────── */
.pos-fab {
  position: fixed;
  right: 24px;
  bottom: 24px;
  z-index: 60;
  display: flex;
  align-items: center;
  gap: 9px;
  background: var(--brand);
  color: #fff;
  text-decoration: none;
  padding: 11px 18px 11px 14px;
  border-radius: 999px;
  font-family: 'Inter', system-ui, sans-serif;
  font-size: 13px;
  font-weight: 700;
  letter-spacing: -.01em;
  opacity: 0.94;
  box-shadow: 0 10px 22px -8px rgba(234, 88, 12, .6), 0 2px 6px rgba(0,0,0,0.12);
  transition:
    right .32s cubic-bezier(.4,0,.2,1),
    gap .32s cubic-bezier(.4,0,.2,1),
    padding .32s cubic-bezier(.4,0,.2,1),
    border-radius .32s cubic-bezier(.4,0,.2,1),
    transform .32s cubic-bezier(.4,0,.2,1),
    opacity .22s ease,
    box-shadow .18s ease,
    filter .18s ease;
}
.pos-fab:hover {
  opacity: 1;
  transform: translateY(-2px);
  box-shadow: 0 14px 28px -8px rgba(234, 88, 12, .7), 0 3px 8px rgba(0,0,0,0.16);
  filter: brightness(1.06);
  color: #fff;
}
.pos-fab:active { transform: translateY(0); }

.pos-fab-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  border-radius: 50%;
  background: rgba(255,255,255,0.18);
  font-size: 12px;
  flex-shrink: 0;
  transition: background-color .25s ease;
}
.pos-fab-label {
  white-space: nowrap;
  overflow: hidden;
  max-width: 120px;
  opacity: 1;
  transition: max-width .32s cubic-bezier(.4,0,.2,1), opacity .2s ease;
}

/* DOCKED — tucks into the right edge as a small icon-only tab. */
.pos-fab--docked {
  right: 0;
  gap: 0;
  padding: 11px 10px 11px 12px;
  border-radius: 999px 0 0 999px;
  opacity: 0.7;
  transform: translateX(4px);
}
.pos-fab--docked:hover { transform: translateX(0); }
.pos-fab--docked .pos-fab-label {
  max-width: 0;
  opacity: 0;
}
.pos-fab--docked .pos-fab-icon { background: transparent; }

@media (max-width: 560px) {
  .pos-fab {
    right: 16px;
    bottom: 16px;
    padding: 13px;
    border-radius: 50%;
  }
  .pos-fab-label { display: none; }
  .pos-fab-icon { width: 18px; height: 18px; background: transparent; }

  .pos-fab--docked {
    right: 0;
    padding: 13px 10px 13px 13px;
    border-radius: 999px 0 0 999px;
  }
}

/* ─── LOGOUT MODAL ────────────────────────────────────── */
.modal-backdrop {
  position: fixed; inset: 0;
  background: var(--c-overlay);
  backdrop-filter: blur(6px);
  z-index: 9999;
  display: flex; align-items: center; justify-content: center;
  padding: 16px;
}
.modal {
  background: var(--c-surface-overlay);
  border-radius: 18px;
  padding: 32px 28px 24px;
  width: 380px;
  max-width: 100%;
  box-shadow: var(--c-shadow-xl);
  text-align: center;
  border: 1px solid var(--c-border);
  transition: background-color 0.22s ease, border-color 0.22s ease;
}
.modal-icon-wrap {
  width: 48px; height: 48px;
  background: var(--brand-soft);
  border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  margin: 0 auto 16px;
  border: 1px solid var(--brand-border);
}
.modal-title { font-size: 17px; font-weight: 700; color: var(--c-text-primary); margin-bottom: 6px; letter-spacing: -.01em; }
.modal-desc  { font-size: 13.5px; color: var(--c-text-muted); margin-bottom: 24px; line-height: 1.6; }
.modal-actions { display: flex; gap: 10px; }
.modal-actions > button { flex: 1; }

.btn-ghost {
  padding: 10px 22px;
  border: 1px solid var(--c-border-strong);
  border-radius: 10px;
  background: var(--c-surface);
  font-size: 13.5px; font-weight: 600;
  color: var(--c-text-secondary);
  cursor: pointer; font-family: inherit;
  transition: background-color 0.18s ease, border-color 0.18s ease, color 0.18s ease;
}
.btn-ghost:hover { background: var(--c-surface-raised); color: var(--c-text-primary); }
.btn-ghost:disabled { opacity: 0.55; cursor: not-allowed; pointer-events: none; }

.btn-danger {
  display: flex; align-items: center; justify-content: center; gap: 8px;
  padding: 10px 22px; border: none; border-radius: 10px;
  background: var(--c-danger);
  font-size: 13.5px; font-weight: 600; color: #fff;
  cursor: pointer; font-family: inherit;
  box-shadow: 0 1px 2px rgba(16,24,40,.12), inset 0 1px 0 rgba(255,255,255,.14);
  transition: filter 0.18s ease, transform 0.18s ease;
}
.btn-danger:hover { filter: brightness(1.08); }
.btn-danger:active { transform: translateY(1px); }
.btn-danger:disabled {
  opacity: 0.75; cursor: not-allowed; pointer-events: none; transform: none;
}
/* min-width keeps the button from resizing when the label switches */
.btn-danger { min-width: 124px; }

/* ─── THEMED TOOLTIP ──────────────────────────────────── */
.nav-tip {
  position: fixed;
  z-index: 9990;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 7px 12px 7px 7px;
  background: var(--c-surface-overlay);
  border: 1px solid var(--c-border-strong);
  border-radius: 12px;
  box-shadow: var(--c-shadow-lg);
  white-space: nowrap;
  pointer-events: none;
}
.nav-tip--right      { transform: translateY(-50%); }
.nav-tip--bottom     { transform: translateX(-50%); }
.nav-tip--bottom-end,
.nav-tip--bottom-start { transform: none; }

/* little arrow pointing back at the trigger */
.nav-tip::before {
  content: '';
  position: absolute;
  width: 9px; height: 9px;
  background: var(--c-surface-overlay);
  border: 1px solid var(--c-border-strong);
}
.nav-tip--right::before {
  left: -5px; top: 50%;
  border-right: none; border-top: none;
  transform: translateY(-50%) rotate(45deg);
  border-bottom-left-radius: 2px;
}
.nav-tip--bottom::before {
  top: -5px; left: 50%;
  border-bottom: none; border-right: none;
  transform: translateX(-50%) rotate(45deg);
  border-top-left-radius: 2px;
}
.nav-tip--bottom-start::before {
  top: -5px; left: var(--arrow-x, 20px);
  border-bottom: none; border-right: none;
  transform: translateX(-50%) rotate(45deg);
  border-top-left-radius: 2px;
}
.nav-tip--bottom-end::before {
  top: -5px; right: var(--arrow-x, 20px);
  border-bottom: none; border-right: none;
  transform: translateX(50%) rotate(45deg);
  border-top-left-radius: 2px;
}

.nav-tip-icon {
  width: 30px; height: 30px;
  border-radius: 8px;
  display: flex; align-items: center; justify-content: center;
  font-size: 13px;
  background: var(--brand-soft);
  color: var(--brand);
  flex-shrink: 0;
}
/* Initials badge (account tooltip): same look as the topbar avatar */
.nav-tip-icon--initials {
  border-radius: 50%;
  background: linear-gradient(135deg, #f97316 0%, #9a3412 100%);
  color: #fff;
  font-size: 11.5px;
  font-weight: 800;
  letter-spacing: .02em;
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .16);
}
.nav-tip-text { display: flex; flex-direction: column; line-height: 1.25; }
.nav-tip-label { font-size: 13px; font-weight: 650; color: var(--c-text-primary); letter-spacing: -.005em; }
.nav-tip-desc  { font-size: 11.5px; font-weight: 500; color: var(--c-text-faint); margin-top: 1px; }
.nav-tip-current {
  margin-left: 4px;
  font-size: 11px; font-weight: 600;
  color: var(--brand);
  background: var(--brand-soft);
  padding: 2px 8px;
  border-radius: 999px;
}

.tip-enter-active { transition: opacity .16s ease, transform .16s cubic-bezier(.2,.8,.2,1); }
.tip-leave-active { transition: opacity .1s ease; }
.tip-enter-from, .tip-leave-to { opacity: 0; }
.tip-enter-from.nav-tip--right      { transform: translate(-6px, -50%); }
.tip-enter-from.nav-tip--bottom     { transform: translate(-50%, -6px); }
.tip-enter-from.nav-tip--bottom-end,
.tip-enter-from.nav-tip--bottom-start { transform: translateY(-6px); }

/* ─── TRANSITIONS ─────────────────────────────────────── */
.fade-enter-active, .fade-leave-active { transition: opacity .22s ease; }
.fade-enter-from,  .fade-leave-to      { opacity: 0; }
.dropdown-enter-active { transition: opacity .18s ease, transform .18s ease; }
.dropdown-leave-active { transition: opacity .14s ease, transform .14s ease; }
.dropdown-enter-from, .dropdown-leave-to { opacity: 0; transform: translateY(-6px) scale(.98); }

/* ═══════════════════════════════════════════════════════
   RESPONSIVE — LAPTOP (≤1180px)
   Not enough room for the long date, so switch to "Sat, Dec 5".
════════════════════════════════════════════════════════ */
@media (max-width: 1180px) {
  .topbar-date-full { display: none; }
  .topbar-date-short { display: inline; }
}

/* ═══════════════════════════════════════════════════════
   RESPONSIVE — TABLET (≤1024px)
════════════════════════════════════════════════════════ */
@media (max-width: 1024px) {
  .topbar { padding: 0 20px; gap: 12px; }
  .search-wrap { flex-basis: 420px; }
  .page-content { padding: 4px 20px 32px; }
}

/* ═══════════════════════════════════════════════════════
   RESPONSIVE — MOBILE (≤768px)
   Sidebar is an off-canvas drawer; the topbar shrinks to fit.
   The date is hidden here (no room), but the wrapper stays as the spacer.
════════════════════════════════════════════════════════ */
@media (max-width: 768px) {
  .topbar { height: 56px; min-height: 56px; padding: 0 14px; gap: 10px; }
  .topbar-actions { gap: 6px; }
  .topbar-date { display: none; }
  .search-kbd { display: none; }
  .search-wrap { flex: 1 1 auto; }
  .topbar-date-wrap { flex: 0 0 0; }
  .search-input { height: 38px; padding-right: 40px; }
  .icon-btn { width: 38px; height: 38px; }
  .user-avatar-sm { width: 32px; height: 32px; }
  .page-content { padding: 4px 14px 28px; }
  .content-inner { max-width: 100%; }

  /* Toasts stay at the very top, centered. */
  .toast-stack { top: calc(env(safe-area-inset-top, 0px) + 8px); width: 300px; max-width: calc(100vw - 20px); }
}

@media (max-width: 400px) {
  .modal { padding: 26px 18px 20px; }
  .notif-menu { right: -48px; }
}

/* Respect reduced-motion: no sliding, pulsing, bouncing or flying */
@media (prefers-reduced-motion: reduce) {
  .sidebar, .sidebar-toggle, .sidebar-toggle i, .pos-fab, .pos-fab-label, .dropdown-enter-active, .dropdown-leave-active,
  .fade-enter-active, .fade-leave-active, .skip-link, .topbar, .tip-enter-active, .tip-leave-active,
  .brand-text {
    transition-duration: .01ms !important;
    transition-delay: 0s !important;
  }
  .loading-bar-fill, .top-progress-fill, .loading-logo, .dot,
  .toast, .bell-ring, .notif-badge--pop {
    animation: none !important;
  }
}
</style>

<style>
/* Unscoped — brand tokens are on :root so every page (and the teleported
   account popup, which lives on <body>) can use them. Only NEW names are
   defined here, so no existing --c-* theme token is touched.
   To make the whole app match, also point --c-accent in theme.css at
   #ea580c (dark: #fb8a3c). */
:root {
  --brand: #ea580c;
  --brand-soft: rgba(234, 88, 12, .10);
  --brand-soft-hover: rgba(234, 88, 12, .16);
  --brand-border: rgba(234, 88, 12, .30);
  --brand-ring: rgba(234, 88, 12, .20);
}
html[data-theme="dark"] {
  --brand: #fb8a3c;
  --brand-soft: rgba(251, 138, 60, .16);
  --brand-soft-hover: rgba(251, 138, 60, .24);
  --brand-border: rgba(251, 138, 60, .36);
  --brand-ring: rgba(251, 138, 60, .26);
}

/* The account popup is teleported to <body>, outside this component's
   scoped attribute (same pattern as the flyout submenu in SidebarDropdown.vue). */
.user-popup-menu {
  position: fixed;
  width: 250px;
  max-width: calc(100vw - 20px);
  background: var(--c-surface-overlay);
  border: 1px solid var(--c-border);
  border-radius: 16px;
  box-shadow: var(--c-shadow-lg);
  z-index: 9999; padding: 6px;
}
.user-popup-header { display: flex; align-items: center; gap: 10px; padding: 10px 10px 12px; }
.pmenu-avatar-wrap   { position: relative; flex-shrink: 0; }
.profile-menu-avatar { width: 38px; height: 38px; border-radius: 50%; display: flex; }
.pmenu-status-dot    { position: absolute; bottom: -1px; right: -1px; width: 11px; height: 11px; background: var(--c-online); border-radius: 50%; border: 2px solid var(--c-surface-overlay); }
.user-popup-id       { min-width: 0; }
.profile-menu-name   { font-size: 13.5px; font-weight: 700; color: var(--c-text-primary); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.profile-menu-email  { font-size: 12px; color: var(--c-text-faint); margin-top: 1px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.profile-menu-role   { font-size: 11.5px; color: var(--c-text-faint); margin-top: 1px; font-weight: 500; }

/* The teleported popup avatar lives outside the scoped styles, so it gets
   its own copy of the avatar look. */
.user-popup-menu .user-avatar-vector {
  display: flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(145deg, #fb923c 0%, #ea580c 55%, #9a3412 100%);
  overflow: hidden;
  box-shadow: inset 0 0 0 1px rgba(255,255,255,0.22), 0 1px 2px rgba(16,24,40,.18);
}
.user-popup-menu .avatar-svg { width: 100%; height: 100%; display: block; }

/* Collapsed-sidebar flyout (teleported from SidebarDropdown.vue): use the
   brand orange for its hover / active tints. */
.flyout {
  --c-accent: var(--brand);
  --c-accent-soft: var(--brand-soft);
  --c-accent-border: var(--brand-border);
}
</style>