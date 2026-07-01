/**
 * Repair CRM — Single Page Application
 * Vanilla JavaScript SPA with hash-based routing
 */

(function () {
  'use strict';

  // ============================================================
  // CONSTANTS & CONFIG
  // ============================================================

  const ROLE_NAMES = {
    mechanic: 'Налагоджувальник',
    electrician: 'Електрик',
    kipiya: 'КВПіА',
    worker: 'Робітник',
    supervisor: 'Керівництво',
    admin: 'Адміністратор',
  };

  const STATUS_LABELS = {
    created: 'Очікує',
    in_progress: 'В роботі',
    completed: 'Виконано',
  };

  const STATUS_ICONS = {
    created: '🟠',
    in_progress: '🔵',
    completed: '🟢',
  };

  const CATEGORY_ICONS = {
    'Бізерби': '⚖️',
    'Упаковка Супів': '📦',
    'Тресійлер': '🚛',
    'Термоформер': '🔥',
    'Вакуумні масажери': '💨',
    "М'ясорубка / мішалка": '🔧',
    'Хантмен / шприц': '💉',
  };

  const REFRESH_INTERVAL = 30000; // 30 seconds

  // ============================================================
  // STATE
  // ============================================================

  const state = {
    user: window.__USER__ || null,
    taskId: window.__TASK_ID__ || null,
    equipment: null,
    tasks: [],
    currentFilter: 'all',
    refreshTimer: null,
    wizard: {
      step: 1,
      category: null,
      equipment: null,
      breakdownType: null,
      description: '',
    },
  };

  // ============================================================
  // API CLIENT
  // ============================================================

  const api = {
    getToken() {
      const match = document.cookie.match(/(?:^|;\s*)session_token=([^;]*)/);
      return match ? decodeURIComponent(match[1]) : null;
    },

    async request(url, options = {}) {
      const token = this.getToken();
      const headers = {
        'Content-Type': 'application/json',
        ...(options.headers || {}),
      };
      if (token) {
        headers['Authorization'] = `Bearer ${token}`;
      }

      try {
        const response = await fetch(url, {
          ...options,
          headers,
          credentials: 'same-origin',
        });

        if (response.status === 401) {
          window.location.href = '/login';
          return null;
        }

        const data = await response.json();
        if (!response.ok) {
          throw new Error(data.error || `HTTP ${response.status}`);
        }
        return data;
      } catch (err) {
        if (err.message !== 'Failed to fetch') {
          throw err;
        }
        throw new Error('Немає з\'єднання з сервером');
      }
    },

    get(url) {
      return this.request(url, { method: 'GET' });
    },

    post(url, body) {
      return this.request(url, { method: 'POST', body: JSON.stringify(body) });
    },

    put(url, body) {
      return this.request(url, { method: 'PUT', body: JSON.stringify(body) });
    },

    del(url) {
      return this.request(url, { method: 'DELETE' });
    },
  };

  // ============================================================
  // UTILITIES
  // ============================================================

  function $(selector, parent = document) {
    return parent.querySelector(selector);
  }

  function $$(selector, parent = document) {
    return [...parent.querySelectorAll(selector)];
  }

  function el(tag, attrs = {}, children = []) {
    const elem = document.createElement(tag);
    for (const [key, val] of Object.entries(attrs)) {
      if (key === 'className') elem.className = val;
      else if (key === 'innerHTML') elem.innerHTML = val;
      else if (key === 'textContent') elem.textContent = val;
      else if (key.startsWith('on')) elem.addEventListener(key.slice(2).toLowerCase(), val);
      else if (key === 'dataset') {
        for (const [dk, dv] of Object.entries(val)) elem.dataset[dk] = dv;
      }
      else elem.setAttribute(key, val);
    }
    for (const child of children) {
      if (typeof child === 'string') elem.appendChild(document.createTextNode(child));
      else if (child) elem.appendChild(child);
    }
    return elem;
  }

  function formatDate(dateStr) {
    if (!dateStr) return '—';
    const d = new Date(dateStr);
    return d.toLocaleDateString('uk-UA', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    });
  }

  function formatDateTime(dateStr) {
    if (!dateStr) return '—';
    const d = new Date(dateStr);
    return d.toLocaleDateString('uk-UA', {
      day: 'numeric',
      month: 'short',
      hour: '2-digit',
      minute: '2-digit',
    });
  }

  function formatTimeAgo(dateStr) {
    if (!dateStr) return '';
    const now = new Date();
    const d = new Date(dateStr);
    const diff = Math.floor((now - d) / 1000);

    if (diff < 60) return 'щойно';
    if (diff < 3600) return `${Math.floor(diff / 60)} хв тому`;
    if (diff < 86400) return `${Math.floor(diff / 3600)} год тому`;
    if (diff < 172800) return 'вчора';
    return formatDateTime(dateStr);
  }

  function roleName(role) {
    return ROLE_NAMES[role] || role;
  }

  function getInitials(name) {
    return name
      .split(' ')
      .map((w) => w[0])
      .join('')
      .toUpperCase()
      .slice(0, 2);
  }

  function isSpecialist(role) {
    return ['mechanic', 'electrician', 'kipiya'].includes(role);
  }

  // ============================================================
  // TOAST NOTIFICATIONS
  // ============================================================

  function showToast(message, type = 'info') {
    let container = $('.toast-container');
    if (!container) {
      container = el('div', { className: 'toast-container', 'aria-live': 'polite' });
      document.body.appendChild(container);
    }

    const icons = { success: '✅', error: '❌', warning: '⚠️', info: 'ℹ️' };
    const toast = el('div', { className: `toast toast--${type}` }, [
      el('span', { className: 'toast__icon', textContent: icons[type] || 'ℹ️' }),
      el('span', { className: 'toast__message', textContent: message }),
    ]);

    container.appendChild(toast);
    setTimeout(() => {
      if (toast.parentNode) toast.remove();
    }, 3000);
  }

  // ============================================================
  // LOADING SPINNER
  // ============================================================

  function showLoading() {
    let overlay = $('.spinner-overlay');
    if (!overlay) {
      overlay = el('div', { className: 'spinner-overlay', 'aria-label': 'Завантаження' }, [
        el('div', { className: 'spinner spinner--lg' }),
      ]);
      document.body.appendChild(overlay);
    }
  }

  function hideLoading() {
    const overlay = $('.spinner-overlay');
    if (overlay) overlay.remove();
  }

  // ============================================================
  // ROUTER
  // ============================================================

  const router = {
    routes: {},
    currentRoute: null,

    register(path, handler) {
      this.routes[path] = handler;
    },

    navigate(hash) {
      window.location.hash = hash;
    },

    getHash() {
      return window.location.hash.slice(1) || '/';
    },

    async resolve() {
      const hash = this.getHash();
      const app = $('#app');
      if (!app) return;

      // Stop auto-refresh from previous page
      if (state.refreshTimer) {
        clearInterval(state.refreshTimer);
        state.refreshTimer = null;
      }

      // Try exact match first
      if (this.routes[hash]) {
        this.currentRoute = hash;
        await this.routes[hash](app);
        this.updateNav(hash);
        return;
      }

      // Try pattern match (e.g., /task/123)
      for (const [pattern, handler] of Object.entries(this.routes)) {
        const regex = new RegExp('^' + pattern.replace(/\{(\w+)\}/g, '(\\d+)') + '$');
        const match = hash.match(regex);
        if (match) {
          this.currentRoute = hash;
          await handler(app, ...match.slice(1));
          this.updateNav(hash);
          return;
        }
      }

      // Default route
      this.navigateToDefault();
    },

    navigateToDefault() {
      if (!state.user) return;
      const role = state.user.role;
      if (role === 'worker') {
        this.navigate('#/create');
      } else if (isSpecialist(role)) {
        this.navigate('#/tasks');
      } else if (role === 'supervisor') {
        this.navigate('#/dashboard');
      } else if (role === 'admin') {
        this.navigate('#/dashboard');
      } else {
        this.navigate('#/tasks');
      }
    },

    updateNav(hash) {
      $$('.bottom-nav__item').forEach((item) => {
        const href = item.getAttribute('data-route');
        if (href && hash.startsWith(href)) {
          item.classList.add('active');
        } else {
          item.classList.remove('active');
        }
      });
    },
  };

  // ============================================================
  // NAVIGATION
  // ============================================================

  function renderNav() {
    const existingNav = $('.bottom-nav');
    if (existingNav) existingNav.remove();

    if (!state.user) return;

    const role = state.user.role;
    const items = [];

    // Tasks list — available to all
    items.push({
      icon: '📋',
      label: 'Заявки',
      route: '#/tasks',
    });

    // Create task — workers and admins
    if (role === 'worker' || role === 'admin') {
      items.push({
        icon: '➕',
        label: 'Створити',
        route: '#/create',
      });
    }

    // Dashboard — supervisors and admins
    if (role === 'supervisor' || role === 'admin') {
      items.push({
        icon: '📊',
        label: 'Звіти',
        route: '#/dashboard',
      });
    }

    // Admin section
    if (role === 'admin') {
      items.push({
        icon: '👥',
        label: 'Користувачі',
        route: '#/admin/users',
      });
    }

    // Logout
    items.push({
      icon: '🚪',
      label: 'Вийти',
      route: '#logout',
    });

    const nav = el('nav', {
      className: 'bottom-nav',
      role: 'navigation',
      'aria-label': 'Головна навігація',
    }, items.map((item) => {
      const btn = el('button', {
        className: 'bottom-nav__item',
        'data-route': item.route === '#logout' ? null : item.route,
        type: 'button',
        'aria-label': item.label,
        onClick: (e) => {
          e.preventDefault();
          if (item.route === '#logout') {
            handleLogout();
          } else {
            router.navigate(item.route);
          }
        },
      }, [
        el('span', { className: 'bottom-nav__icon', textContent: item.icon }),
        el('span', { className: 'bottom-nav__label', textContent: item.label }),
      ]);
      return btn;
    }));

    document.body.appendChild(nav);
  }

  async function handleLogout() {
    try {
      await api.post('/api/v1/auth/logout', {});
    } catch (_) { /* ignore */ }
    document.cookie = 'session_token=; Max-Age=0; path=/;';
    window.location.href = '/login';
  }

  // ============================================================
  // PAGE: TASK LIST
  // ============================================================

  async function renderTaskList(container) {
    container.innerHTML = '';

    const page = el('div', { className: 'page-container' });
    container.appendChild(page);

    // Header
    const header = el('div', { className: 'page-header' }, [
      el('h1', { className: 'page-title', textContent: 'Заявки' }),
      el('p', { className: 'page-subtitle', textContent: `${roleName(state.user.role)} · ${state.user.name}` }),
    ]);
    page.appendChild(header);

    // Filter tabs
    const filters = [
      { key: 'all', label: 'Всі' },
      { key: 'created', label: 'Очікує' },
      { key: 'in_progress', label: 'В роботі' },
      { key: 'completed', label: 'Виконано' },
    ];

    const tabs = el('div', { className: 'filter-tabs', role: 'tablist' });
    filters.forEach((f) => {
      const tab = el('button', {
        className: `filter-tab${state.currentFilter === f.key ? ' active' : ''}`,
        role: 'tab',
        'aria-selected': state.currentFilter === f.key ? 'true' : 'false',
        textContent: f.label,
        onClick: () => {
          state.currentFilter = f.key;
          loadTasks(page, listContainer);
          $$('.filter-tab', tabs).forEach((t) => {
            t.classList.remove('active');
            t.setAttribute('aria-selected', 'false');
          });
          tab.classList.add('active');
          tab.setAttribute('aria-selected', 'true');
        },
      });
      tabs.appendChild(tab);
    });
    page.appendChild(tabs);

    // Task list container
    const listContainer = el('div', { className: 'task-list', role: 'list' });
    page.appendChild(listContainer);

    // Load tasks
    await loadTasks(page, listContainer);

    // Auto-refresh
    state.refreshTimer = setInterval(() => {
      loadTasks(page, listContainer, true);
    }, REFRESH_INTERVAL);
  }

  async function loadTasks(page, listContainer, silent = false) {
    if (!silent) {
      listContainer.innerHTML = '';
      for (let i = 0; i < 3; i++) {
        listContainer.appendChild(el('div', { className: 'skeleton skeleton--card' }));
      }
    }

    try {
      const params = new URLSearchParams();
      if (state.currentFilter !== 'all') {
        params.set('status', state.currentFilter);
      }
      const data = await api.get(`/api/v1/tasks?${params}`);
      state.tasks = data.tasks || data || [];

      listContainer.innerHTML = '';

      if (state.tasks.length === 0) {
        listContainer.appendChild(
          el('div', { className: 'empty-state' }, [
            el('div', { className: 'empty-state__icon', textContent: '📭' }),
            el('h3', { className: 'empty-state__title', textContent: 'Заявок немає' }),
            el('p', { className: 'empty-state__text', textContent: 'Нових заявок поки що не створено' }),
          ])
        );
        return;
      }

      // Update filter counts
      const counts = { all: state.tasks.length };
      state.tasks.forEach((t) => {
        counts[t.status] = (counts[t.status] || 0) + 1;
      });

      state.tasks.forEach((task) => {
        listContainer.appendChild(renderTaskCard(task));
      });
    } catch (err) {
      if (!silent) {
        listContainer.innerHTML = '';
        listContainer.appendChild(
          el('div', { className: 'empty-state' }, [
            el('div', { className: 'empty-state__icon', textContent: '⚠️' }),
            el('h3', { className: 'empty-state__title', textContent: 'Помилка завантаження' }),
            el('p', { className: 'empty-state__text', textContent: err.message }),
            el('button', {
              className: 'btn btn-secondary',
              textContent: 'Спробувати знову',
              onClick: () => loadTasks(page, listContainer),
            }),
          ])
        );
      }
    }
  }

  function renderTaskCard(task) {
    const card = el('div', {
      className: `task-card task-card--${task.status}`,
      role: 'listitem',
      onClick: () => router.navigate(`#/task/${task.id}`),
    }, [
      el('div', { className: 'task-card__header' }, [
        el('div', {}, [
          el('span', { className: 'task-card__id', textContent: `#${task.id}` }),
          el('div', { className: 'task-card__equipment', textContent: task.equipment_name || task.equipment || '—' }),
          el('div', { className: 'task-card__category', textContent: task.category_name || task.category || '' }),
        ]),
        el('span', {
          className: `badge badge--${task.status}`,
          innerHTML: `<span class="badge__dot"></span> ${STATUS_LABELS[task.status] || task.status}`,
        }),
      ]),
      el('div', { className: 'task-card__problem' }, [
        el('span', { className: 'task-card__problem-icon', textContent: '⚡' }),
        el('span', { textContent: task.breakdown_name || task.breakdown_type || task.problem || '—' }),
      ]),
      el('div', { className: 'task-card__footer' }, [
        el('span', { className: 'task-card__time', innerHTML: `🕐 ${formatTimeAgo(task.created_at)}` }),
        task.views_count !== undefined
          ? el('span', { className: 'task-card__views', innerHTML: `👁 ${task.views_count || 0}` })
          : el('span'),
      ]),
    ]);

    return card;
  }

  // ============================================================
  // PAGE: TASK DETAIL
  // ============================================================

  async function renderTaskDetail(container, taskId) {
    container.innerHTML = '';

    const page = el('div', { className: 'page-container task-detail' });
    container.appendChild(page);

    // Back button
    page.appendChild(el('button', {
      className: 'task-detail__back',
      innerHTML: '← Назад до заявок',
      onClick: () => router.navigate('#/tasks'),
    }));

    // Loading
    page.appendChild(el('div', { className: 'loading-placeholder' }, [
      el('div', { className: 'spinner' }),
      el('div', { className: 'loading-placeholder__text', textContent: 'Завантаження заявки...' }),
    ]));

    try {
      // Register view
      api.post(`/api/v1/tasks/${taskId}/view`, {}).catch(() => {});

      const data = await api.get(`/api/v1/tasks/${taskId}`);
      const task = data.task || data;

      // Clear loading
      page.innerHTML = '';

      // Back button
      page.appendChild(el('button', {
        className: 'task-detail__back',
        innerHTML: '← Назад до заявок',
        onClick: () => router.navigate('#/tasks'),
      }));

      // Title
      page.appendChild(el('div', { className: 'page-header' }, [
        el('h1', { className: 'page-title', textContent: `Заявка #${task.id}` }),
        el('div', { style: 'margin-top: 8px;' }, [
          el('span', {
            className: `badge badge--${task.status}`,
            innerHTML: `<span class="badge__dot"></span> ${STATUS_LABELS[task.status]}`,
          }),
        ]),
      ]));

      // Main info section
      const infoSection = el('div', { className: 'task-detail__section' }, [
        el('div', { className: 'task-detail__section-title', textContent: 'Інформація' }),
      ]);

      const rows = [
        ['Обладнання', task.equipment_name || task.equipment || '—'],
        ['Категорія', task.category_name || task.category || '—'],
        ['Проблема', task.breakdown_name || task.breakdown_type || '—'],
        ['Створив', task.created_by_name || task.creator || '—'],
        ['Дата створення', formatDateTime(task.created_at)],
      ];

      if (task.accepted_by_name || task.accepted_by) {
        rows.push(['Прийняв', task.accepted_by_name || '—']);
        rows.push(['Дата прийняття', formatDateTime(task.accepted_at)]);
      }

      if (task.completed_at) {
        rows.push(['Дата виконання', formatDateTime(task.completed_at)]);
      }

      if (task.time_spent_minutes) {
        rows.push(['Час виконання', `${task.time_spent_minutes} хв`]);
      }

      rows.forEach(([label, value]) => {
        infoSection.appendChild(el('div', { className: 'task-detail__info-row' }, [
          el('span', { className: 'task-detail__info-label', textContent: label }),
          el('span', { className: 'task-detail__info-value', textContent: value }),
        ]));
      });

      page.appendChild(infoSection);

      // Description
      if (task.description) {
        const descSection = el('div', { className: 'task-detail__section' }, [
          el('div', { className: 'task-detail__section-title', textContent: 'Опис' }),
          el('div', { className: 'task-detail__description', textContent: task.description }),
        ]);
        page.appendChild(descSection);
      }

      // Completion comment
      if (task.completion_comment) {
        const commentSection = el('div', { className: 'task-detail__section' }, [
          el('div', { className: 'task-detail__section-title', textContent: 'Коментар виконавця' }),
          el('div', { className: 'task-detail__description', textContent: task.completion_comment }),
        ]);
        page.appendChild(commentSection);
      }

      // View tracking section
      renderViewTracking(page, task);

      // Action buttons
      renderTaskActions(page, task);

    } catch (err) {
      page.innerHTML = '';
      page.appendChild(el('button', {
        className: 'task-detail__back',
        innerHTML: '← Назад до заявок',
        onClick: () => router.navigate('#/tasks'),
      }));
      page.appendChild(el('div', { className: 'empty-state' }, [
        el('div', { className: 'empty-state__icon', textContent: '❌' }),
        el('h3', { className: 'empty-state__title', textContent: 'Помилка' }),
        el('p', { className: 'empty-state__text', textContent: err.message }),
      ]));
    }
  }

  function renderViewTracking(page, task) {
    const views = task.views || [];
    const expectedViewers = task.expected_viewers || task.target_users || [];

    const viewedUserIds = new Set(views.map((v) => v.user_id));

    const viewedList = views.map((v) => ({
      name: v.user_name || v.name || '—',
      role: v.user_role || v.role || '',
      time: v.viewed_at,
    }));

    const pendingList = expectedViewers
      .filter((u) => !viewedUserIds.has(u.id))
      .map((u) => ({
        name: u.name || '—',
        role: u.role || '',
      }));

    const section = el('div', { className: 'view-tracking' }, [
      el('div', { className: 'view-tracking__title', textContent: 'Відстеження переглядів' }),
    ]);

    // Viewed group
    const viewedGroup = el('div', { className: 'view-tracking__group' }, [
      el('div', { className: 'view-tracking__group-header view-tracking__group-header--viewed', textContent: `👁 Переглянули (${viewedList.length})` }),
    ]);

    if (viewedList.length === 0) {
      viewedGroup.appendChild(el('div', { className: 'view-tracking__empty', textContent: 'Ніхто ще не переглянув' }));
    } else {
      const list = el('ul', { className: 'view-tracking__list' });
      viewedList.forEach((v) => {
        list.appendChild(el('li', { className: 'view-tracking__item' }, [
          el('div', { className: 'view-tracking__user' }, [
            el('div', {
              className: 'view-tracking__avatar view-tracking__avatar--viewed',
              textContent: getInitials(v.name),
            }),
            el('div', {}, [
              el('div', { className: 'view-tracking__name', textContent: v.name }),
              el('div', { className: 'view-tracking__role', textContent: roleName(v.role) }),
            ]),
          ]),
          el('div', { className: 'view-tracking__time', textContent: formatDateTime(v.time) }),
        ]));
      });
      viewedGroup.appendChild(list);
    }
    section.appendChild(viewedGroup);

    // Pending group
    const pendingGroup = el('div', { className: 'view-tracking__group' }, [
      el('div', { className: 'view-tracking__group-header view-tracking__group-header--pending', textContent: `⏳ Ще не переглянули (${pendingList.length})` }),
    ]);

    if (pendingList.length === 0) {
      pendingGroup.appendChild(el('div', { className: 'view-tracking__empty', textContent: 'Всі переглянули' }));
    } else {
      const list = el('ul', { className: 'view-tracking__list' });
      pendingList.forEach((v) => {
        list.appendChild(el('li', { className: 'view-tracking__item' }, [
          el('div', { className: 'view-tracking__user' }, [
            el('div', {
              className: 'view-tracking__avatar view-tracking__avatar--pending',
              textContent: getInitials(v.name),
            }),
            el('div', {}, [
              el('div', { className: 'view-tracking__name', textContent: v.name }),
              el('div', { className: 'view-tracking__role', textContent: roleName(v.role) }),
            ]),
          ]),
          el('span', { className: 'view-tracking__time text-warning', textContent: 'Не переглянуто' }),
        ]));
      });
      pendingGroup.appendChild(list);
    }
    section.appendChild(pendingGroup);

    page.appendChild(section);
  }

  function renderTaskActions(page, task) {
    const role = state.user.role;
    const isTaskSpecialist = isSpecialist(role);

    if (task.status === 'created' && isTaskSpecialist) {
      const actions = el('div', { className: 'task-detail__actions' }, [
        el('button', {
          className: 'btn btn-primary btn-lg btn-block',
          textContent: '🔧 Прийняти в роботу',
          onClick: async (e) => {
            const btn = e.currentTarget;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner spinner--inline"></span> Обробка...';
            try {
              await api.put(`/api/v1/tasks/${task.id}/accept`, {});
              showToast('Заявку прийнято в роботу!', 'success');
              renderTaskDetail($('#app'), task.id);
            } catch (err) {
              showToast(err.message, 'error');
              btn.disabled = false;
              btn.textContent = '🔧 Прийняти в роботу';
            }
          },
        }),
      ]);
      page.appendChild(actions);
    }

    if (task.status === 'in_progress' && (isTaskSpecialist || role === 'admin')) {
      const acceptedByMe = task.accepted_by == state.user.id;
      if (acceptedByMe || role === 'admin') {
        const form = el('div', { className: 'complete-form' }, [
          el('h3', { className: 'complete-form__title', textContent: '✅ Завершити заявку' }),
          el('div', { className: 'form-group' }, [
            el('label', { className: 'form-label', textContent: 'Коментар' }),
            el('textarea', {
              className: 'form-textarea',
              id: 'complete-comment',
              placeholder: 'Опишіть що було зроблено...',
              rows: '3',
            }),
          ]),
          el('div', { className: 'form-group' }, [
            el('label', { className: 'form-label', textContent: 'Час виконання (хвилини)' }),
            el('input', {
              className: 'form-input',
              id: 'complete-time',
              type: 'number',
              min: '1',
              max: '9999',
              placeholder: 'Наприклад: 30',
            }),
          ]),
          el('button', {
            className: 'btn btn-success btn-lg btn-block',
            textContent: '✅ Виконано',
            onClick: async (e) => {
              const comment = $('#complete-comment').value.trim();
              const timeSpent = parseInt($('#complete-time').value) || 0;

              if (!timeSpent || timeSpent < 1) {
                showToast('Вкажіть час виконання', 'warning');
                return;
              }

              const btn = e.currentTarget;
              btn.disabled = true;
              btn.innerHTML = '<span class="spinner spinner--inline"></span> Обробка...';

              try {
                await api.put(`/api/v1/tasks/${task.id}/complete`, {
                  comment: comment,
                  time_spent: timeSpent,
                });
                showToast('Заявку виконано!', 'success');
                renderTaskDetail($('#app'), task.id);
              } catch (err) {
                showToast(err.message, 'error');
                btn.disabled = false;
                btn.textContent = '✅ Виконано';
              }
            },
          }),
          el('hr', {
            style: 'border: none; border-top: 1px solid var(--border-color); margin: 20px 0;'
          }),
          el('button', {
            className: 'btn btn-secondary btn-lg btn-block',
            style: 'background: #E5E5EA; color: #007AFF; box-shadow: none; font-weight: 500;',
            textContent: '🔄 Перенаправити на іншого...',
            onClick: () => {
              const sec = $('#redirect-section');
              if (sec) {
                sec.style.display = sec.style.display === 'none' ? 'block' : 'none';
                if (sec.style.display === 'block') {
                  sec.scrollIntoView({ behavior: 'smooth' });
                }
              }
            }
          }),
          el('div', {
            id: 'redirect-section',
            style: 'display: none; margin-top: 20px; border-top: 1px solid var(--border-color); padding-top: 16px;'
          }, [
            el('h3', { className: 'complete-form__title', style: 'margin-top: 0;', textContent: '🔄 Перенаправлення заявки' }),
            el('div', { className: 'form-group' }, [
              el('label', { className: 'form-label', textContent: 'Спеціалізація (кому перенаправити)' }),
              el('div', { style: 'display: flex; gap: 16px; margin: 12px 0;' }, [
                el('label', { style: 'display: flex; align-items: center; gap: 8px; font-weight: normal; cursor: pointer;' }, [
                  el('input', { type: 'checkbox', name: 'redirect-role', value: 'mechanic', checked: task.required_roles.includes('mechanic') }),
                  el('span', { textContent: 'Налагоджувальник' }),
                ]),
                el('label', { style: 'display: flex; align-items: center; gap: 8px; font-weight: normal; cursor: pointer;' }, [
                  el('input', { type: 'checkbox', name: 'redirect-role', value: 'electrician', checked: task.required_roles.includes('electrician') }),
                  el('span', { textContent: 'Електрик' }),
                ]),
                el('label', { style: 'display: flex; align-items: center; gap: 8px; font-weight: normal; cursor: pointer;' }, [
                  el('input', { type: 'checkbox', name: 'redirect-role', value: 'kipiya', checked: task.required_roles.includes('kipiya') }),
                  el('span', { textContent: 'КВПіА' }),
                ]),
              ]),
            ]),
            el('div', { className: 'form-group' }, [
              el('label', { className: 'form-label', textContent: 'Причина перенаправлення *' }),
              el('textarea', {
                className: 'form-textarea',
                id: 'redirect-comment',
                placeholder: 'Вкажіть причину перенаправлення (наприклад: потрібна робота КВПіА для калібрування)...',
                rows: '3',
              }),
            ]),
            el('button', {
              className: 'btn btn-primary btn-lg btn-block',
              textContent: '🔄 Перенаправити заявку',
              onClick: async (e) => {
                const comment = $('#redirect-comment').value.trim();
                const checkboxes = document.querySelectorAll('input[name="redirect-role"]:checked');
                const targetRoles = Array.from(checkboxes).map(cb => cb.value);

                if (targetRoles.length === 0) {
                  showToast('Виберіть хоча б одну роль', 'warning');
                  return;
                }
                if (!comment) {
                  showToast('Вкажіть причину перенаправлення', 'warning');
                  return;
                }

                const btn = e.currentTarget;
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner spinner--inline"></span> Обробка...';

                try {
                  await api.post(`/api/v1/tasks/${task.id}/redirect`, {
                    comment: comment,
                    target_roles: targetRoles,
                  });
                  showToast('Заявку успішно перенаправлено!', 'success');
                  renderTaskDetail($('#app'), task.id);
                } catch (err) {
                  showToast(err.message, 'error');
                  btn.disabled = false;
                  btn.textContent = '🔄 Перенаправити заявку';
                }
              },
            }),
          ]),
        ]);
        page.appendChild(form);
      }
    }

    // Admin actions: Delete task
    if (role === 'admin') {
      const adminActions = el('div', {
        className: 'task-detail__actions',
        style: 'margin-top: 24px; border-top: 1px dashed var(--border-color); padding-top: 20px;'
      }, [
        el('h4', {
          style: 'margin: 0 0 12px 0; color: var(--error-color); font-size: 14px; font-weight: 600;',
          textContent: '⚙️ Панель адміністратора'
        }),
        el('button', {
          className: 'btn btn-block btn-lg',
          style: 'background: #FF3B30; color: white;',
          textContent: '🗑️ Видалити цю заявку',
          onClick: async (e) => {
            if (!confirm(`Ви впевнені, що хочете видалити заявку #${task.id}?`)) return;
            
            const btn = e.currentTarget;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner spinner--inline"></span> Видалення...';
            
            try {
              await api.del(`/api/v1/tasks/${task.id}`);
              showToast('Заявку успішно видалено!', 'success');
              router.navigate('#/tasks');
            } catch (err) {
              showToast(err.message, 'error');
              btn.disabled = false;
              btn.textContent = '🗑️ Видалити цю заявку';
            }
          }
        })
      ]);
      page.appendChild(adminActions);
    }
  }

  // ============================================================
  // PAGE: CREATE TASK (Multi-step Wizard)
  // ============================================================

  async function renderCreateTask(container) {
    container.innerHTML = '';

    const page = el('div', { className: 'page-container wizard' });
    container.appendChild(page);

    // Header
    page.appendChild(el('div', { className: 'page-header' }, [
      el('h1', { className: 'page-title', textContent: 'Нова заявка' }),
      el('p', { className: 'page-subtitle', textContent: 'Оберіть обладнання та тип поломки' }),
    ]));

    // Load equipment tree if not loaded
    if (!state.equipment) {
      const loader = el('div', { className: 'loading-placeholder' }, [
        el('div', { className: 'spinner' }),
        el('div', { className: 'loading-placeholder__text', textContent: 'Завантаження обладнання...' }),
      ]);
      page.appendChild(loader);

      try {
        const data = await api.get('/api/v1/equipment');
        state.equipment = data.categories || data;
        loader.remove();
      } catch (err) {
        page.innerHTML = '';
        page.appendChild(el('div', { className: 'empty-state' }, [
          el('div', { className: 'empty-state__icon', textContent: '⚠️' }),
          el('h3', { className: 'empty-state__title', textContent: 'Помилка завантаження' }),
          el('p', { className: 'empty-state__text', textContent: err.message }),
          el('button', {
            className: 'btn btn-secondary',
            textContent: 'Спробувати знову',
            onClick: () => renderCreateTask(container),
          }),
        ]));
        return;
      }
    }

    // Reset wizard
    state.wizard = { step: 1, category: null, equipment: null, breakdownType: null, description: '' };

    renderWizardStep(page);
  }

  function renderWizardStep(page) {
    // Remove existing wizard content
    const existing = $('.wizard__content', page);
    if (existing) existing.remove();

    const content = el('div', { className: 'wizard__content' });

    // Progress indicator
    const steps = [
      { num: 1, label: 'Категорія' },
      { num: 2, label: 'Обладнання' },
      { num: 3, label: 'Поломка' },
      { num: 4, label: 'Підтвердження' },
    ];

    const progress = el('div', { className: 'wizard__progress', role: 'progressbar' });
    steps.forEach((s, i) => {
      let statusClass = 'upcoming';
      if (s.num < state.wizard.step) statusClass = 'completed';
      else if (s.num === state.wizard.step) statusClass = 'active';

      progress.appendChild(el('div', { className: `wizard__step-indicator wizard__step-indicator--${statusClass}` }, [
        el('span', {
          className: 'wizard__step-number',
          textContent: s.num < state.wizard.step ? '✓' : String(s.num),
        }),
        el('span', { className: 'wizard__step-label', textContent: s.label }),
      ]));

      if (i < steps.length - 1) {
        progress.appendChild(el('div', { className: 'wizard__step-divider' }));
      }
    });
    content.appendChild(progress);

    // Breadcrumb
    if (state.wizard.step > 1) {
      const breadcrumb = el('div', { className: 'wizard__breadcrumb' });
      if (state.wizard.category) {
        breadcrumb.appendChild(el('span', {
          className: 'wizard__breadcrumb-item',
          textContent: state.wizard.category.name,
          onClick: () => { state.wizard.step = 1; state.wizard.category = null; state.wizard.equipment = null; state.wizard.breakdownType = null; renderWizardStep(page); },
        }));
      }
      if (state.wizard.equipment) {
        breadcrumb.appendChild(el('span', { className: 'wizard__breadcrumb-sep', textContent: '›' }));
        breadcrumb.appendChild(el('span', {
          className: 'wizard__breadcrumb-item',
          textContent: state.wizard.equipment.name,
          onClick: () => { state.wizard.step = 2; state.wizard.equipment = null; state.wizard.breakdownType = null; renderWizardStep(page); },
        }));
      }
      if (state.wizard.breakdownType) {
        breadcrumb.appendChild(el('span', { className: 'wizard__breadcrumb-sep', textContent: '›' }));
        breadcrumb.appendChild(el('span', {
          className: 'wizard__breadcrumb-item',
          textContent: state.wizard.breakdownType.name,
          onClick: () => { state.wizard.step = 3; state.wizard.breakdownType = null; renderWizardStep(page); },
        }));
      }
      content.appendChild(breadcrumb);
    }

    // Step content
    switch (state.wizard.step) {
      case 1: renderStep1Category(content, page); break;
      case 2: renderStep2Equipment(content, page); break;
      case 3: renderStep3Breakdown(content, page); break;
      case 4: renderStep4Confirm(content, page); break;
    }

    page.appendChild(content);
  }

  function renderStep1Category(content, page) {
    content.appendChild(el('h2', {
      style: 'font-size: 20px; font-weight: 600; margin-bottom: 16px;',
      textContent: 'Оберіть категорію обладнання',
    }));

    const grid = el('div', { className: 'wizard__grid' });

    state.equipment.forEach((cat) => {
      const icon = CATEGORY_ICONS[cat.name] || '🔩';
      const equipCount = (cat.equipments || []).length;

      grid.appendChild(el('div', {
        className: 'wizard__option',
        onClick: () => {
          state.wizard.category = cat;
          // If only one equipment, auto-select it
          if (equipCount === 1) {
            state.wizard.equipment = cat.equipments[0];
            state.wizard.step = 3;
          } else {
            state.wizard.step = 2;
          }
          renderWizardStep(page);
        },
      }, [
        el('span', { className: 'wizard__option-icon', textContent: icon }),
        el('span', { className: 'wizard__option-name', textContent: cat.name }),
        el('span', { className: 'wizard__option-count', textContent: `${equipCount} од. обладнання` }),
      ]));
    });

    content.appendChild(grid);
  }

  function renderStep2Equipment(content, page) {
    const cat = state.wizard.category;
    content.appendChild(el('h2', {
      style: 'font-size: 20px; font-weight: 600; margin-bottom: 16px;',
      textContent: `Оберіть обладнання — ${cat.name}`,
    }));

    const grid = el('div', { className: 'wizard__grid' });

    (cat.equipments || []).forEach((eq) => {
      grid.appendChild(el('div', {
        className: 'wizard__option',
        onClick: () => {
          state.wizard.equipment = eq;
          state.wizard.step = 3;
          renderWizardStep(page);
        },
      }, [
        el('span', { className: 'wizard__option-icon', textContent: '⚙️' }),
        el('span', { className: 'wizard__option-name', textContent: eq.name }),
      ]));
    });

    content.appendChild(grid);

    // Back button
    content.appendChild(el('div', { className: 'wizard__nav' }, [
      el('button', {
        className: 'btn btn-ghost',
        textContent: '← Назад',
        onClick: () => {
          state.wizard.step = 1;
          state.wizard.category = null;
          renderWizardStep(page);
        },
      }),
    ]));
  }

  function renderStep3Breakdown(content, page) {
    const eq = state.wizard.equipment;
    content.appendChild(el('h2', {
      style: 'font-size: 20px; font-weight: 600; margin-bottom: 16px;',
      textContent: `Тип поломки — ${eq.name}`,
    }));

    const grid = el('div', { className: 'wizard__grid' });

    (eq.breakdown_types || eq.breakdowns || []).forEach((bt) => {
      grid.appendChild(el('div', {
        className: 'wizard__option',
        onClick: () => {
          state.wizard.breakdownType = bt;
          if (bt.is_custom) {
            // Show description input before confirm
            state.wizard.step = 4;
            state.wizard.needsDescription = true;
          } else {
            state.wizard.step = 4;
            state.wizard.needsDescription = false;
          }
          renderWizardStep(page);
        },
      }, [
        el('span', { className: 'wizard__option-icon', textContent: bt.is_custom ? '✏️' : '⚡' }),
        el('span', { className: 'wizard__option-name', textContent: bt.name }),
      ]));
    });

    content.appendChild(grid);

    // Back button
    content.appendChild(el('div', { className: 'wizard__nav' }, [
      el('button', {
        className: 'btn btn-ghost',
        textContent: '← Назад',
        onClick: () => {
          const cat = state.wizard.category;
          if ((cat.equipments || []).length === 1) {
            state.wizard.step = 1;
            state.wizard.category = null;
            state.wizard.equipment = null;
          } else {
            state.wizard.step = 2;
            state.wizard.equipment = null;
          }
          renderWizardStep(page);
        },
      }),
    ]));
  }

  function renderStep4Confirm(content, page) {
    const w = state.wizard;

    content.appendChild(el('h2', {
      style: 'font-size: 20px; font-weight: 600; margin-bottom: 16px;',
      textContent: 'Підтвердження заявки',
    }));

    // Summary
    const summary = el('div', { className: 'wizard__summary' }, [
      el('div', { className: 'wizard__summary-row' }, [
        el('span', { className: 'wizard__summary-label', textContent: 'Категорія' }),
        el('span', { className: 'wizard__summary-value', textContent: w.category.name }),
      ]),
      el('div', { className: 'wizard__summary-row' }, [
        el('span', { className: 'wizard__summary-label', textContent: 'Обладнання' }),
        el('span', { className: 'wizard__summary-value', textContent: w.equipment.name }),
      ]),
      el('div', { className: 'wizard__summary-row' }, [
        el('span', { className: 'wizard__summary-label', textContent: 'Тип поломки' }),
        el('span', { className: 'wizard__summary-value', textContent: w.breakdownType.name }),
      ]),
    ]);
    content.appendChild(summary);

    // Description field for custom breakdowns
    if (w.needsDescription || w.breakdownType.is_custom) {
      const descGroup = el('div', { className: 'form-group' }, [
        el('label', { className: 'form-label', textContent: 'Опис проблеми *' }),
        el('textarea', {
          className: 'form-textarea',
          id: 'wizard-description',
          placeholder: 'Детально опишіть проблему...',
          rows: '4',
          value: w.description || '',
        }),
      ]);
      content.appendChild(descGroup);
    }

    // Submit buttons
    const nav = el('div', { className: 'wizard__nav', style: 'flex-direction: column;' }, [
      el('button', {
        className: 'btn btn-primary btn-lg btn-block',
        textContent: '📝 Створити заявку',
        id: 'wizard-submit',
        onClick: async (e) => {
          const btn = e.currentTarget;
          const descInput = $('#wizard-description');
          const description = descInput ? descInput.value.trim() : '';

          if (w.breakdownType.is_custom && !description) {
            showToast('Опишіть проблему', 'warning');
            if (descInput) {
              descInput.classList.add('error');
              descInput.focus();
            }
            return;
          }

          btn.disabled = true;
          btn.innerHTML = '<span class="spinner spinner--inline"></span> Створення...';

          try {
            await api.post('/api/v1/tasks', {
              equipment_id: w.equipment.id,
              breakdown_type_id: w.breakdownType.id,
              description: description || null,
            });
            showToast('Заявку створено!', 'success');
            // Reset wizard
            state.wizard = { step: 1, category: null, equipment: null, breakdownType: null, description: '' };
            router.navigate('#/tasks');
          } catch (err) {
            showToast(err.message, 'error');
            btn.disabled = false;
            btn.textContent = '📝 Створити заявку';
          }
        },
      }),
      el('button', {
        className: 'btn btn-ghost btn-block',
        textContent: '← Назад',
        onClick: () => {
          state.wizard.step = 3;
          state.wizard.breakdownType = null;
          renderWizardStep(page);
        },
      }),
    ]);
    content.appendChild(nav);
  }

  // ============================================================
  // PAGE: DASHBOARD
  // ============================================================

  async function renderDashboard(container) {
    container.innerHTML = '';

    const page = el('div', { className: 'page-container page-container--wide' });
    container.appendChild(page);

    page.appendChild(el('div', { className: 'page-header' }, [
      el('h1', { className: 'page-title', textContent: 'Звіти' }),
      el('p', { className: 'page-subtitle', textContent: 'Статистика ремонтних робіт' }),
    ]));

    // Filters
    const filtersRow = el('div', { className: 'dashboard-filters' });

    const dateFrom = el('input', {
      className: 'form-input',
      type: 'date',
      id: 'filter-date-from',
      style: 'flex: 1;',
    });
    const dateTo = el('input', {
      className: 'form-input',
      type: 'date',
      id: 'filter-date-to',
      style: 'flex: 1;',
    });

    // Set default dates (last 30 days)
    const now = new Date();
    const monthAgo = new Date(now);
    monthAgo.setDate(monthAgo.getDate() - 30);
    dateFrom.value = monthAgo.toISOString().split('T')[0];
    dateTo.value = now.toISOString().split('T')[0];

    const applyBtn = el('button', {
      className: 'btn btn-secondary btn-sm',
      textContent: '🔍 Застосувати',
      onClick: () => loadDashboardData(page, dateFrom.value, dateTo.value),
    });

    filtersRow.appendChild(dateFrom);
    filtersRow.appendChild(dateTo);
    filtersRow.appendChild(applyBtn);
    page.appendChild(filtersRow);

    // Loading placeholder
    const dataContainer = el('div', { id: 'dashboard-data' });
    page.appendChild(dataContainer);

    await loadDashboardData(page, dateFrom.value, dateTo.value);
  }

  async function loadDashboardData(page, dateFrom, dateTo) {
    const dataContainer = $('#dashboard-data', page);
    if (!dataContainer) return;

    dataContainer.innerHTML = '';
    dataContainer.appendChild(el('div', { className: 'loading-placeholder' }, [
      el('div', { className: 'spinner' }),
      el('div', { className: 'loading-placeholder__text', textContent: 'Завантаження статистики...' }),
    ]));

    try {
      const params = new URLSearchParams();
      if (dateFrom) params.set('date_from', dateFrom);
      if (dateTo) params.set('date_to', dateTo);

      const data = await api.get(`/api/v1/stats?${params}`);
      const stats = data.stats || data;
      
      const byStatus = stats.tasks_by_status || {};
      const responseTime = stats.response_time || {};
      const perEquipment = stats.per_equipment || [];
      const perWorker = stats.per_worker || [];
      const recentTasks = stats.recent_tasks || [];

      dataContainer.innerHTML = '';

      // Stat cards
      const statsGrid = el('div', { className: 'stats-grid' });

      const cards = [
        { icon: '📋', value: byStatus.total ?? 0, label: 'Всього заявок' },
        { icon: '🟠', value: byStatus.created ?? 0, label: 'Очікують' },
        { icon: '🔵', value: byStatus.in_progress ?? 0, label: 'В роботі' },
        { icon: '🟢', value: byStatus.completed ?? 0, label: 'Виконано' },
      ];

      if (responseTime.avg_minutes !== undefined && responseTime.avg_minutes !== null) {
        cards.push({
          icon: '⏱️',
          value: `${Math.round(responseTime.avg_minutes)} хв`,
          label: 'Сер. час реакції',
        });
      }

      cards.forEach((c) => {
        statsGrid.appendChild(el('div', { className: 'stat-card' }, [
          el('div', { className: 'stat-card__icon', textContent: c.icon }),
          el('div', { className: 'stat-card__value', textContent: String(c.value) }),
          el('div', { className: 'stat-card__label', textContent: c.label }),
        ]));
      });

      dataContainer.appendChild(statsGrid);

      // Bar chart — breakdowns per equipment
      if (perEquipment.length > 0) {
        const maxVal = Math.max(...perEquipment.map((e) => e.task_count || 0), 1);
        const chart = el('div', { className: 'chart-section' }, [
          el('h3', { className: 'chart-section__title', textContent: '📊 Заявки за обладнанням' }),
        ]);

        perEquipment.forEach((item) => {
          const val = item.task_count || 0;
          const pct = Math.round((val / maxVal) * 100);
          const bar = el('div', { className: 'chart-bar' }, [
            el('span', { className: 'chart-bar__label', textContent: item.equipment_name || '—' }),
            el('div', { className: 'chart-bar__track' }, [
              el('div', {
                className: 'chart-bar__fill',
                style: `width: ${pct}%`,
              }, pct > 15 ? [el('span', { className: 'chart-bar__value', textContent: String(val) })] : []),
            ]),
            pct <= 15 ? el('span', { className: 'chart-bar__value--outside', textContent: String(val) }) : null,
          ].filter(Boolean));
          chart.appendChild(bar);
        });

        dataContainer.appendChild(chart);
      }

      // Department stats section
      const perDepartment = stats.per_department || [];
      if (perDepartment.length > 0) {
        const deptSection = el('div', { className: 'chart-section' }, [
          el('h3', { className: 'chart-section__title', textContent: '⏱️ Ефективність відділів (швидкість реагування та виконання)' }),
          el('div', { style: 'overflow-x: auto; margin-top: 12px;' }, [
            el('table', { style: 'width: 100%; border-collapse: collapse; text-align: left; font-size: 13px;' }, [
              el('thead', {}, [
                el('tr', { style: 'border-bottom: 2px solid var(--border-color); color: var(--text-secondary); font-weight: 600;' }, [
                  el('th', { style: 'padding: 8px;', textContent: 'Відділ' }),
                  el('th', { style: 'padding: 8px; text-align: center;', textContent: 'Прийнято' }),
                  el('th', { style: 'padding: 8px; text-align: center;', textContent: 'Виконано' }),
                  el('th', { style: 'padding: 8px; text-align: right;', textContent: 'Сер. час реакції (прийняття)' }),
                  el('th', { style: 'padding: 8px; text-align: right;', textContent: 'Сер. час виконання (робота)' }),
                ])
              ]),
              el('tbody', {}, perDepartment.map(dept => {
                const formatTime = (mins) => {
                  if (mins === null || mins === undefined) return '—';
                  if (mins < 60) return `${Math.round(mins)} хв`;
                  const hrs = Math.floor(mins / 60);
                  const remMins = Math.round(mins % 60);
                  return `${hrs} год ${remMins} хв`;
                };

                return el('tr', { style: 'border-bottom: 1px solid var(--border-color);' }, [
                  el('td', { style: 'padding: 10px 8px; font-weight: 600;', textContent: dept.label }),
                  el('td', { style: 'padding: 10px 8px; text-align: center;', textContent: String(dept.tasks_accepted) }),
                  el('td', { style: 'padding: 10px 8px; text-align: center;', textContent: String(dept.tasks_completed) }),
                  el('td', { style: 'padding: 10px 8px; text-align: right;', textContent: formatTime(dept.avg_acceptance_minutes) }),
                  el('td', { style: 'padding: 10px 8px; text-align: right;', textContent: formatTime(dept.avg_completion_minutes) }),
                ]);
              }))
            ])
          ])
        ]);
        dataContainer.appendChild(deptSection);
      }

      // Specialist performance stats section
      const perMechanic = stats.per_mechanic || [];
      if (perMechanic.length > 0) {
        const mechSection = el('div', { className: 'chart-section' }, [
          el('h3', { className: 'chart-section__title', textContent: '🛠️ Статистика роботи спеціалістів' }),
          el('div', { style: 'overflow-x: auto; margin-top: 12px;' }, [
            el('table', { style: 'width: 100%; border-collapse: collapse; text-align: left; font-size: 13px;' }, [
              el('thead', {}, [
                el('tr', { style: 'border-bottom: 2px solid var(--border-color); color: var(--text-secondary); font-weight: 600;' }, [
                  el('th', { style: 'padding: 8px;', textContent: 'Спеціаліст' }),
                  el('th', { style: 'padding: 8px;', textContent: 'Посада' }),
                  el('th', { style: 'padding: 8px; text-align: center;', textContent: 'В роботі' }),
                  el('th', { style: 'padding: 8px; text-align: center;', textContent: 'Виконано' }),
                  el('th', { style: 'padding: 8px; text-align: right;', textContent: 'Час реакції + роботи (сер.)' }),
                  el('th', { style: 'padding: 8px; text-align: right;', textContent: 'Заявлений робочий час (сер.)' }),
                ])
              ]),
              el('tbody', {}, perMechanic.map(mech => {
                const formatTime = (mins) => {
                  if (mins === null || mins === undefined) return '—';
                  if (mins < 60) return `${Math.round(mins)} хв`;
                  const hrs = Math.floor(mins / 60);
                  const remMins = Math.round(mins % 60);
                  return `${hrs} год ${remMins} хв`;
                };

                const activeCount = Math.max(0, mech.tasks_accepted - mech.tasks_completed);

                return el('tr', { style: 'border-bottom: 1px solid var(--border-color);' }, [
                  el('td', { style: 'padding: 10px 8px; font-weight: 500;', textContent: mech.name }),
                  el('td', { style: 'padding: 10px 8px;', textContent: ROLE_NAMES[mech.role] || mech.role }),
                  el('td', { style: 'padding: 10px 8px; text-align: center;', textContent: String(activeCount) }),
                  el('td', { style: 'padding: 10px 8px; text-align: center;', textContent: String(mech.tasks_completed) }),
                  el('td', { style: 'padding: 10px 8px; text-align: right;', textContent: formatTime(mech.avg_completion_minutes) }),
                  el('td', { style: 'padding: 10px 8px; text-align: right;', textContent: mech.avg_time_spent ? `${Math.round(mech.avg_time_spent)} хв` : '—' }),
                ]);
              }))
            ])
          ])
        ]);
        dataContainer.appendChild(mechSection);
      }

      // Worker task creation stats section
      if (perWorker.length > 0) {
        const workerSection = el('div', { className: 'chart-section' }, [
          el('h3', { className: 'chart-section__title', textContent: '👤 Активність робітників (створення заявок)' }),
          el('div', { style: 'overflow-x: auto; margin-top: 12px;' }, [
            el('table', { style: 'width: 100%; border-collapse: collapse; text-align: left; font-size: 13px;' }, [
              el('thead', {}, [
                el('tr', { style: 'border-bottom: 2px solid var(--border-color); color: var(--text-secondary); font-weight: 600;' }, [
                  el('th', { style: 'padding: 8px;', textContent: 'Робітник' }),
                  el('th', { style: 'padding: 8px; text-align: center;', textContent: 'Створено заявок' }),
                ])
              ]),
              el('tbody', {}, perWorker.map(worker => {
                return el('tr', { style: 'border-bottom: 1px solid var(--border-color);' }, [
                  el('td', { style: 'padding: 10px 8px; font-weight: 500;', textContent: worker.name }),
                  el('td', { style: 'padding: 10px 8px; text-align: center; font-weight: 600; color: var(--accent-color);', textContent: String(worker.tasks_created) }),
                ]);
              }))
            ])
          ])
        ]);
        dataContainer.appendChild(workerSection);
      }

      // Recent tasks
      if (recentTasks.length > 0) {
        const recentSection = el('div', { className: 'chart-section' }, [
          el('h3', { className: 'chart-section__title', textContent: '🕐 Останні заявки' }),
        ]);

        const taskList = el('div', { className: 'task-list' });
        recentTasks.forEach((task) => {
          taskList.appendChild(renderTaskCard(task));
        });
        recentSection.appendChild(taskList);
        dataContainer.appendChild(recentSection);
      }

    } catch (err) {
      dataContainer.innerHTML = '';
      dataContainer.appendChild(el('div', { className: 'empty-state' }, [
        el('div', { className: 'empty-state__icon', textContent: '⚠️' }),
        el('h3', { className: 'empty-state__title', textContent: 'Помилка завантаження' }),
        el('p', { className: 'empty-state__text', textContent: err.message }),
      ]));
    }
  }

  // ============================================================
  // PAGE: ADMIN USERS
  // ============================================================

  async function renderAdminUsers(container) {
    container.innerHTML = '';

    const page = el('div', { className: 'page-container' });
    container.appendChild(page);

    page.appendChild(el('div', { className: 'page-header' }, [
      el('h1', { className: 'page-title', textContent: 'Адміністрування' }),
      el('p', { className: 'page-subtitle', textContent: 'Керування користувачами та налаштуваннями системи' }),
    ]));

    // Tab buttons
    let activeTab = 'users'; // 'users', 'equipment' or 'settings'
    
    const tabContainer = el('div', { 
      style: 'display: flex; gap: 8px; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; flex-wrap: wrap;' 
    });
    page.appendChild(tabContainer);

    const contentContainer = el('div', { className: 'admin-content' });
    page.appendChild(contentContainer);

    function updateTabs() {
      tabContainer.innerHTML = '';
      
      const usersTab = el('button', {
        className: 'btn',
        style: activeTab === 'users' 
          ? 'background: var(--accent-color); color: white; padding: 8px 16px; font-size: 14px;' 
          : 'background: transparent; color: var(--text-color); border: 1px solid var(--border-color); padding: 8px 16px; font-size: 14px; box-shadow: none;',
        textContent: '👥 Користувачі',
        onClick: () => {
          activeTab = 'users';
          updateTabs();
          renderUsersTab(contentContainer, container);
        }
      });

      const equipmentTab = el('button', {
        className: 'btn',
        style: activeTab === 'equipment' 
          ? 'background: var(--accent-color); color: white; padding: 8px 16px; font-size: 14px;' 
          : 'background: transparent; color: var(--text-color); border: 1px solid var(--border-color); padding: 8px 16px; font-size: 14px; box-shadow: none;',
        textContent: '🌳 Структура обладнання',
        onClick: () => {
          activeTab = 'equipment';
          updateTabs();
          renderEquipmentTab(contentContainer);
        }
      });
      
      const settingsTab = el('button', {
        className: 'btn',
        style: activeTab === 'settings' 
          ? 'background: var(--accent-color); color: white; padding: 8px 16px; font-size: 14px;' 
          : 'background: transparent; color: var(--text-color); border: 1px solid var(--border-color); padding: 8px 16px; font-size: 14px; box-shadow: none;',
        textContent: '⚙️ Налаштування',
        onClick: () => {
          activeTab = 'settings';
          updateTabs();
          renderSettingsTab(contentContainer);
        }
      });
      
      tabContainer.appendChild(usersTab);
      tabContainer.appendChild(equipmentTab);
      tabContainer.appendChild(settingsTab);
    }

    // Default tab
    updateTabs();
    renderUsersTab(contentContainer, container);
  }

  async function renderUsersTab(contentContainer, mainContainer) {
    contentContainer.innerHTML = '';
    
    // Add user and db management buttons
    contentContainer.appendChild(el('div', { style: 'margin-bottom: 20px; display: flex; gap: 12px; flex-wrap: wrap;' }, [
      el('button', {
        className: 'btn btn-primary',
        textContent: '➕ Додати користувача',
        onClick: () => showUserModal(null, contentContainer),
      }),
      el('button', {
        className: 'btn',
        style: 'background: #FF3B30; color: white;',
        textContent: '🗑️ Очистити всі заявки',
        onClick: async () => {
          if (!confirm("⚠️ УВАГА! Це безповоротно видалить ВСІ заявки та статистику переглядів з бази даних!")) return;
          const confirmText = prompt("Для підтвердження введіть слово 'ОЧИСТИТИ' (великими літерами):");
          if (confirmText !== 'ОЧИСТИТИ') {
            showToast('Скасовано', 'info');
            return;
          }
          
          showLoading();
          try {
            await api.del('/api/v1/tasks');
            showToast('Усі заявки успішно видалено!', 'success');
            renderUsersTab(contentContainer, mainContainer);
          } catch (err) {
            showToast(err.message, 'error');
          } finally {
            hideLoading();
          }
        }
      })
    ]));

    const listContainer = el('div', { className: 'user-list', id: 'user-list' });
    contentContainer.appendChild(listContainer);

    await loadUsers(listContainer, contentContainer);
  }

  async function renderSettingsTab(contentContainer) {
    contentContainer.innerHTML = '';
    
    // Skeleton loading
    contentContainer.appendChild(el('div', { className: 'skeleton skeleton--card', style: 'height: 300px;' }));
    
    try {
      const settings = await api.get('/api/v1/settings');
      contentContainer.innerHTML = '';
      
      const form = el('div', { className: 'complete-form', style: 'max-width: 600px; margin: 0;' }, [
        el('h3', { className: 'complete-form__title', textContent: '⚙️ Налаштування Telegram та Системи' }),
        
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Токен Telegram-бота' }),
          el('input', {
            className: 'form-input',
            id: 'settings-bot-token',
            type: 'text',
            value: settings.bot_token || '',
            placeholder: '123456789:ABCdef...'
          })
        ]),
        
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'URL сайту (без слішу в кінці)' }),
          el('input', {
            className: 'form-input',
            id: 'settings-site-url',
            type: 'text',
            value: settings.site_url || '',
            placeholder: 'https://zac.dniprovska.net'
          })
        ]),
        
        el('div', { className: 'form-group', style: 'margin-top: 20px; border-top: 1px solid var(--border-color); padding-top: 16px;' }, [
          el('h4', { style: 'margin: 0 0 12px 0; font-size: 15px; font-weight: 600;', textContent: 'Спільні Telegram-групи для сповіщень' }),
          el('p', { style: 'font-size: 12px; color: var(--text-secondary); margin: 0 0 12px 0;', textContent: 'Вкажіть ID чатів Telegram (починаються з мінуса), куди дублюватимуться сповіщення про заявки.' })
        ]),
        
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Група Налагоджувальників' }),
          el('input', {
            className: 'form-input',
            id: 'settings-chat-mechanic',
            type: 'text',
            value: settings.chat_mechanic || '',
            placeholder: '-100...'
          })
        ]),
        
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Група Електриків' }),
          el('input', {
            className: 'form-input',
            id: 'settings-chat-electrician',
            type: 'text',
            value: settings.chat_electrician || '',
            placeholder: '-100...'
          })
        ]),
        
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Група КВПіА' }),
          el('input', {
            className: 'form-input',
            id: 'settings-chat-kipiya',
            type: 'text',
            value: settings.chat_kipiya || '',
            placeholder: '-100...'
          })
        ]),
        
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Група Робітників (звіти про виконання)' }),
          el('input', {
            className: 'form-input',
            id: 'settings-chat-worker',
            type: 'text',
            value: settings.chat_worker || '',
            placeholder: '-100...'
          })
        ]),
        
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Група Керівництва (ескалація)' }),
          el('input', {
            className: 'form-input',
            id: 'settings-chat-supervisor',
            type: 'text',
            value: settings.chat_supervisor || '',
            placeholder: '-100...'
          })
        ]),
        
        el('button', {
          className: 'btn btn-primary btn-lg btn-block',
          style: 'margin-top: 20px;',
          textContent: '💾 Зберегти налаштування',
          onClick: async (e) => {
            const btn = e.currentTarget;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner spinner--inline"></span> Збереження...';
            
            const payload = {
              bot_token: $('#settings-bot-token').value.trim(),
              site_url: $('#settings-site-url').value.trim(),
              chat_mechanic: $('#settings-chat-mechanic').value.trim(),
              chat_electrician: $('#settings-chat-electrician').value.trim(),
              chat_kipiya: $('#settings-chat-kipiya').value.trim(),
              chat_worker: $('#settings-chat-worker').value.trim(),
              chat_supervisor: $('#settings-chat-supervisor').value.trim(),
            };
            
            try {
              await api.put('/api/v1/settings', payload);
              showToast('Налаштування успішно збережено!', 'success');
              renderSettingsTab(contentContainer);
            } catch (err) {
              showToast(err.message, 'error');
              btn.disabled = false;
              btn.textContent = '💾 Зберегти налаштування';
            }
          }
        })
      ]);
      
      contentContainer.appendChild(form);
      
    } catch (err) {
      contentContainer.innerHTML = '';
      contentContainer.appendChild(el('div', { className: 'empty-state' }, [
        el('div', { className: 'empty-state__icon', textContent: '❌' }),
        el('h3', { className: 'empty-state__title', textContent: 'Помилка завантаження' }),
        el('p', { className: 'empty-state__text', textContent: err.message }),
      ]));
    }
  }

  // ============================================================
  // TAB: EQUIPMENT MATRIX EDITOR
  // ============================================================

  async function renderEquipmentTab(contentContainer) {
    contentContainer.innerHTML = '';
    
    // Skeleton loader
    contentContainer.appendChild(el('div', { className: 'skeleton skeleton--card', style: 'height: 400px;' }));
    
    try {
      const data = await api.get('/api/v1/equipment');
      const categories = data.categories || [];
      contentContainer.innerHTML = '';
      
      // Control bar
      const controlBar = el('div', { style: 'margin-bottom: 20px; display: flex; gap: 12px;' }, [
        el('button', {
          className: 'btn btn-primary',
          textContent: '➕ Додати категорію',
          onClick: () => showCategoryModal(null, contentContainer),
        })
      ]);
      contentContainer.appendChild(controlBar);

      if (categories.length === 0) {
        contentContainer.appendChild(el('div', { className: 'empty-state' }, [
          el('div', { className: 'empty-state__icon', textContent: '🌳' }),
          el('h3', { className: 'empty-state__title', textContent: 'Немає категорій' }),
          el('p', { className: 'empty-state__text', textContent: 'Створіть першу категорію обладнання' }),
        ]));
        return;
      }

      // Hierarchy container
      const treeContainer = el('div', { 
        className: 'equipment-tree-editor',
        style: 'display: flex; flex-direction: column; gap: 16px; background: white; padding: 20px; border-radius: 16px; border: 1px solid var(--border-color);'
      });

      categories.forEach((cat) => {
        // Category Block
        const catHeader = el('div', {
          style: 'display: flex; align-items: center; justify-content: space-between; background: #F2F2F7; padding: 12px 16px; border-radius: 10px; font-weight: 600; font-size: 16px;'
        }, [
          el('span', { textContent: `📁 ${cat.name} (сортування: ${cat.sort_order})` }),
          el('div', { style: 'display: flex; gap: 8px;' }, [
            el('button', {
              className: 'btn btn-sm',
              style: 'background: #E5E5EA; color: var(--text-color); box-shadow: none; font-size: 12px; padding: 4px 8px;',
              textContent: '➕ Обладнання',
              onClick: (e) => {
                e.stopPropagation();
                showEquipmentModal(cat.id, null, contentContainer);
              }
            }),
            el('button', {
              className: 'btn btn-sm',
              style: 'background: #E5E5EA; color: var(--text-color); box-shadow: none; font-size: 12px; padding: 4px 8px;',
              textContent: '✏️',
              onClick: (e) => {
                e.stopPropagation();
                showCategoryModal(cat, contentContainer);
              }
            }),
            el('button', {
              className: 'btn btn-sm',
              style: 'background: #FF3B30; color: white; box-shadow: none; font-size: 12px; padding: 4px 8px;',
              textContent: '🗑️',
              onClick: async (e) => {
                e.stopPropagation();
                if (cat.equipments && cat.equipments.length > 0) {
                  showToast('Неможливо видалити категорію, що містить обладнання', 'warning');
                  return;
                }
                if (!confirm(`Видалити категорію "${cat.name}"?`)) return;
                try {
                  await api.del(`/api/v1/equipment/categories/${cat.id}`);
                  showToast('Категорію видалено', 'success');
                  renderEquipmentTab(contentContainer);
                } catch (err) {
                  showToast(err.message, 'error');
                }
              }
            })
          ])
        ]);

        const eqList = el('div', {
          style: 'padding-left: 20px; display: flex; flex-direction: column; gap: 12px; margin-top: 8px; margin-bottom: 16px;'
        });

        if (cat.equipments && cat.equipments.length > 0) {
          cat.equipments.forEach((eq) => {
            // Equipment block
            const eqHeader = el('div', {
              style: 'display: flex; align-items: center; justify-content: space-between; border-left: 3px solid var(--accent-color); padding: 8px 12px; background: #FAFAFC; border-radius: 0 8px 8px 0; font-size: 14px; font-weight: 500;'
            }, [
              el('span', { textContent: `💻 ${eq.name} (сортування: ${eq.sort_order})` }),
              el('div', { style: 'display: flex; gap: 8px;' }, [
                el('button', {
                  className: 'btn btn-sm',
                  style: 'background: #E5E5EA; color: var(--text-color); box-shadow: none; font-size: 11px; padding: 3px 6px;',
                  textContent: '➕ Поломка',
                  onClick: (e) => {
                    e.stopPropagation();
                    showBreakdownModal(eq.id, null, contentContainer);
                  }
                }),
                el('button', {
                  className: 'btn btn-sm',
                  style: 'background: #E5E5EA; color: var(--text-color); box-shadow: none; font-size: 11px; padding: 3px 6px;',
                  textContent: '✏️',
                  onClick: (e) => {
                    e.stopPropagation();
                    showEquipmentModal(cat.id, eq, contentContainer);
                  }
                }),
                el('button', {
                  className: 'btn btn-sm',
                  style: 'background: #FF3B30; color: white; box-shadow: none; font-size: 11px; padding: 3px 6px;',
                  textContent: '🗑️',
                  onClick: async (e) => {
                    e.stopPropagation();
                    if (eq.breakdown_types && eq.breakdown_types.length > 0) {
                      showToast('Неможливо видалити обладнання з типами поломок', 'warning');
                      return;
                    }
                    if (!confirm(`Видалити обладнання "${eq.name}"?`)) return;
                    try {
                      await api.del(`/api/v1/equipment/items/${eq.id}`);
                      showToast('Обладнання видалено', 'success');
                      renderEquipmentTab(contentContainer);
                    } catch (err) {
                      showToast(err.message, 'error');
                    }
                  }
                })
              ])
            ]);

            const btList = el('div', {
              style: 'padding-left: 20px; display: flex; flex-direction: column; gap: 8px; margin-top: 4px; margin-bottom: 8px;'
            });

            if (eq.breakdown_types && eq.breakdown_types.length > 0) {
              eq.breakdown_types.forEach((bt) => {
                // Breakdown type row
                const rolesBadges = bt.required_roles.map(r => {
                  let name = ROLE_NAMES[r] || r;
                  let color = '#8E8E93';
                  if (r === 'mechanic') color = '#007AFF';
                  if (r === 'electrician') color = '#34C759';
                  if (r === 'kipiya') color = '#FF9500';
                  return el('span', {
                    style: `background: ${color}20; color: ${color}; font-size: 11px; font-weight: 600; padding: 2px 6px; border-radius: 4px; margin-right: 4px;`,
                    textContent: name
                  });
                });

                const btRow = el('div', {
                  style: 'display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #E5E5EA; padding: 6px 8px; font-size: 13px;'
                }, [
                  el('div', { style: 'display: flex; flex-direction: column; gap: 4px;' }, [
                    el('div', { style: 'display: flex; align-items: center; gap: 8px;' }, [
                      el('span', { style: 'font-weight: 500;', textContent: bt.name }),
                      bt.is_custom ? el('span', { style: 'background: #E5E5EA; color: #8E8E93; font-size: 10px; padding: 1px 4px; border-radius: 3px;', textContent: 'Власне поле опису ("Інше")' }) : null
                    ].filter(Boolean)),
                    el('div', { style: 'display: flex; flex-wrap: wrap; margin-top: 2px;' }, rolesBadges)
                  ]),
                  el('div', { style: 'display: flex; gap: 6px;' }, [
                    el('button', {
                      className: 'btn btn-sm',
                      style: 'background: transparent; color: var(--text-color); box-shadow: none; font-size: 11px; padding: 2px 4px; border: 1px solid var(--border-color);',
                      textContent: '✏️',
                      onClick: (e) => {
                        e.stopPropagation();
                        showBreakdownModal(eq.id, bt, contentContainer);
                      }
                    }),
                    el('button', {
                      className: 'btn btn-sm',
                      style: 'background: transparent; color: #FF3B30; box-shadow: none; font-size: 11px; padding: 2px 4px; border: 1px solid #FF3B3020;',
                      textContent: '🗑️',
                      onClick: async (e) => {
                        e.stopPropagation();
                        if (!confirm(`Видалити тип поломки "${bt.name}"?`)) return;
                        try {
                          await api.del(`/api/v1/equipment/breakdowns/${bt.id}`);
                          showToast('Тип поломки видалено', 'success');
                          renderEquipmentTab(contentContainer);
                        } catch (err) {
                          showToast(err.message, 'error');
                        }
                      }
                    })
                  ])
                ]);
                btList.appendChild(btRow);
              });
            } else {
              btList.appendChild(el('div', {
                style: 'font-size: 12px; color: var(--text-secondary); italic; padding: 4px;',
                textContent: '— Немає типів поломок'
              }));
            }

            eqList.appendChild(eqHeader);
            eqList.appendChild(btList);
          });
        } else {
          eqList.appendChild(el('div', {
            style: 'font-size: 13px; color: var(--text-secondary); italic; padding: 4px;',
            textContent: '— Немає обладнання в цій категорії'
          }));
        }

        treeContainer.appendChild(catHeader);
        treeContainer.appendChild(eqList);
      });

      contentContainer.appendChild(treeContainer);

    } catch (err) {
      contentContainer.innerHTML = '';
      contentContainer.appendChild(el('div', { className: 'empty-state' }, [
        el('div', { className: 'empty-state__icon', textContent: '❌' }),
        el('h3', { className: 'empty-state__title', textContent: 'Помилка завантаження' }),
        el('p', { className: 'empty-state__text', textContent: err.message }),
      ]));
    }
  }

  function showCategoryModal(category = null, contentContainer) {
    const isEdit = !!category;
    const overlay = el('div', { className: 'modal-overlay' });

    const modal = el('div', { className: 'modal', role: 'dialog', 'aria-modal': 'true' }, [
      el('div', { className: 'modal__header' }, [
        el('h2', { className: 'modal__title', textContent: isEdit ? '✏️ Редагувати категорію' : '➕ Додати категорію' }),
      ]),
      el('div', { className: 'modal__body' }, [
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Назва категорії' }),
          el('input', {
            className: 'form-input',
            id: 'cat-modal-name',
            type: 'text',
            placeholder: 'Наприклад: Бізерби',
            value: isEdit ? category.name : '',
          }),
        ]),
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Порядок сортування (число)' }),
          el('input', {
            className: 'form-input',
            id: 'cat-modal-sort',
            type: 'number',
            placeholder: '0',
            value: isEdit ? category.sort_order : '0',
          }),
        ]),
      ]),
      el('div', { className: 'modal__footer' }, [
        el('button', {
          className: 'btn btn-ghost',
          textContent: 'Скасувати',
          onClick: () => overlay.remove(),
        }),
        el('button', {
          className: 'btn btn-primary',
          textContent: isEdit ? 'Зберегти' : 'Створити',
          onClick: async (e) => {
            const btn = e.currentTarget;
            const name = $('#cat-modal-name').value.trim();
            const sortOrder = parseInt($('#cat-modal-sort').value) || 0;

            if (!name) {
              showToast('Заповніть назву категорії', 'warning');
              return;
            }

            btn.disabled = true;
            btn.innerHTML = '<span class="spinner spinner--inline"></span>';

            const body = { name, sort_order: sortOrder };

            try {
              if (isEdit) {
                await api.put(`/api/v1/equipment/categories/${category.id}`, body);
                showToast('Категорію оновлено', 'success');
              } else {
                await api.post('/api/v1/equipment/categories', body);
                showToast('Категорію створено', 'success');
              }
              overlay.remove();
              renderEquipmentTab(contentContainer);
            } catch (err) {
              showToast(err.message, 'error');
              btn.disabled = false;
              btn.textContent = isEdit ? 'Зберегти' : 'Створити';
            }
          },
        }),
      ]),
    ]);

    overlay.appendChild(modal);
    document.body.appendChild(overlay);
    setTimeout(() => $('#cat-modal-name').focus(), 100);
  }

  function showEquipmentModal(categoryId, equipment = null, contentContainer) {
    const isEdit = !!equipment;
    const overlay = el('div', { className: 'modal-overlay' });

    const modal = el('div', { className: 'modal', role: 'dialog', 'aria-modal': 'true' }, [
      el('div', { className: 'modal__header' }, [
        el('h2', { className: 'modal__title', textContent: isEdit ? '✏️ Редагувати обладнання' : '➕ Додати обладнання' }),
      ]),
      el('div', { className: 'modal__body' }, [
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Назва обладнання (машини)' }),
          el('input', {
            className: 'form-input',
            id: 'eq-modal-name',
            type: 'text',
            placeholder: 'Наприклад: Супи 1',
            value: isEdit ? equipment.name : '',
          }),
        ]),
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Порядок сортування (число)' }),
          el('input', {
            className: 'form-input',
            id: 'eq-modal-sort',
            type: 'number',
            placeholder: '0',
            value: isEdit ? equipment.sort_order : '0',
          }),
        ]),
      ]),
      el('div', { className: 'modal__footer' }, [
        el('button', {
          className: 'btn btn-ghost',
          textContent: 'Скасувати',
          onClick: () => overlay.remove(),
        }),
        el('button', {
          className: 'btn btn-primary',
          textContent: isEdit ? 'Зберегти' : 'Створити',
          onClick: async (e) => {
            const btn = e.currentTarget;
            const name = $('#eq-modal-name').value.trim();
            const sortOrder = parseInt($('#eq-modal-sort').value) || 0;

            if (!name) {
              showToast('Заповніть назву обладнання', 'warning');
              return;
            }

            btn.disabled = true;
            btn.innerHTML = '<span class="spinner spinner--inline"></span>';

            const body = { category_id: categoryId, name, sort_order: sortOrder };

            try {
              if (isEdit) {
                await api.put(`/api/v1/equipment/items/${equipment.id}`, body);
                showToast('Обладнання оновлено', 'success');
              } else {
                await api.post('/api/v1/equipment/items', body);
                showToast('Обладнання створено', 'success');
              }
              overlay.remove();
              renderEquipmentTab(contentContainer);
            } catch (err) {
              showToast(err.message, 'error');
              btn.disabled = false;
              btn.textContent = isEdit ? 'Зберегти' : 'Створити';
            }
          },
        }),
      ]),
    ]);

    overlay.appendChild(modal);
    document.body.appendChild(overlay);
    setTimeout(() => $('#eq-modal-name').focus(), 100);
  }

  function showBreakdownModal(equipmentId, breakdown = null, contentContainer) {
    const isEdit = !!breakdown;
    const overlay = el('div', { className: 'modal-overlay' });

    const modal = el('div', { className: 'modal', role: 'dialog', 'aria-modal': 'true' }, [
      el('div', { className: 'modal__header' }, [
        el('h2', { className: 'modal__title', textContent: isEdit ? '✏️ Редагувати тип поломки' : '➕ Додати тип поломки' }),
      ]),
      el('div', { className: 'modal__body' }, [
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Назва типу поломки' }),
          el('input', {
            className: 'form-input',
            id: 'bt-modal-name',
            type: 'text',
            placeholder: 'Наприклад: Не запускається',
            value: isEdit ? breakdown.name : '',
          }),
        ]),
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Хто повинен отримувати сповіщення? (Ролі)' }),
          el('div', { style: 'display: flex; flex-direction: column; gap: 8px; margin-top: 8px;' }, [
            el('label', { style: 'display: flex; align-items: center; gap: 8px; font-weight: normal; cursor: pointer;' }, [
              el('input', { type: 'checkbox', id: 'role-mechanic', checked: isEdit ? breakdown.required_roles.includes('mechanic') : false }),
              el('span', { textContent: 'Налагоджувальник (mechanic)' }),
            ]),
            el('label', { style: 'display: flex; align-items: center; gap: 8px; font-weight: normal; cursor: pointer;' }, [
              el('input', { type: 'checkbox', id: 'role-electrician', checked: isEdit ? breakdown.required_roles.includes('electrician') : false }),
              el('span', { textContent: 'Електрик (electrician)' }),
            ]),
            el('label', { style: 'display: flex; align-items: center; gap: 8px; font-weight: normal; cursor: pointer;' }, [
              el('input', { type: 'checkbox', id: 'role-kipiya', checked: isEdit ? breakdown.required_roles.includes('kipiya') : false }),
              el('span', { textContent: 'КВПіА (kipiya)' }),
            ]),
          ]),
        ]),
        el('div', { className: 'form-group', style: 'margin-top: 16px;' }, [
          el('label', { style: 'display: flex; align-items: center; gap: 8px; font-weight: normal; cursor: pointer;' }, [
            el('input', { type: 'checkbox', id: 'bt-modal-custom', checked: isEdit ? breakdown.is_custom : false }),
            el('span', { style: 'font-weight: 500;', textContent: 'Власне поле опису ("Інше")' }),
          ]),
          el('p', { style: 'font-size: 11px; color: var(--text-secondary); margin: 4px 0 0 24px;', textContent: 'Дозволяє робітнику ввести довільний текст опису поломки під час створення заявки.' })
        ]),
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Порядок сортування (число)' }),
          el('input', {
            className: 'form-input',
            id: 'bt-modal-sort',
            type: 'number',
            placeholder: '0',
            value: isEdit ? breakdown.sort_order : '0',
          }),
        ]),
      ]),
      el('div', { className: 'modal__footer' }, [
        el('button', {
          className: 'btn btn-ghost',
          textContent: 'Скасувати',
          onClick: () => overlay.remove(),
        }),
        el('button', {
          className: 'btn btn-primary',
          textContent: isEdit ? 'Зберегти' : 'Створити',
          onClick: async (e) => {
            const btn = e.currentTarget;
            const name = $('#bt-modal-name').value.trim();
            const isCustom = $('#bt-modal-custom').checked ? 1 : 0;
            const sortOrder = parseInt($('#bt-modal-sort').value) || 0;

            const requiredRoles = [];
            if ($('#role-mechanic').checked) requiredRoles.push('mechanic');
            if ($('#role-electrician').checked) requiredRoles.push('electrician');
            if ($('#role-kipiya').checked) requiredRoles.push('kipiya');

            if (!name) {
              showToast('Заповніть назву поломки', 'warning');
              return;
            }

            if (requiredRoles.length === 0) {
              showToast('Виберіть хоча б одну роль для сповіщень', 'warning');
              return;
            }

            btn.disabled = true;
            btn.innerHTML = '<span class="spinner spinner--inline"></span>';

            const body = {
              equipment_id: equipmentId,
              name,
              required_roles: requiredRoles,
              is_custom: isCustom,
              sort_order: sortOrder
            };

            try {
              if (isEdit) {
                await api.put(`/api/v1/equipment/breakdowns/${breakdown.id}`, body);
                showToast('Тип поломки оновлено', 'success');
              } else {
                await api.post('/api/v1/equipment/breakdowns', body);
                showToast('Тип поломки створено', 'success');
              }
              overlay.remove();
              renderEquipmentTab(contentContainer);
            } catch (err) {
              showToast(err.message, 'error');
              btn.disabled = false;
              btn.textContent = isEdit ? 'Зберегти' : 'Створити';
            }
          },
        }),
      ]),
    ]);

    overlay.appendChild(modal);
    document.body.appendChild(overlay);
    setTimeout(() => $('#bt-modal-name').focus(), 100);
  }

  async function loadUsers(listContainer, page) {
    listContainer.innerHTML = '';
    for (let i = 0; i < 3; i++) {
      listContainer.appendChild(el('div', { className: 'skeleton skeleton--card' }));
    }

    try {
      const data = await api.get('/api/v1/users');
      const users = data.users || data || [];

      listContainer.innerHTML = '';

      if (users.length === 0) {
        listContainer.appendChild(el('div', { className: 'empty-state' }, [
          el('div', { className: 'empty-state__icon', textContent: '👥' }),
          el('h3', { className: 'empty-state__title', textContent: 'Користувачів не знайдено' }),
        ]));
        return;
      }

      users.forEach((user) => {
        listContainer.appendChild(el('div', { className: 'user-item' }, [
          el('div', { className: 'user-item__info' }, [
            el('div', { className: 'user-item__avatar', textContent: getInitials(user.name) }),
            el('div', { style: 'min-width: 0;' }, [
              el('div', { className: 'user-item__name', textContent: user.name }),
              el('div', { className: 'user-item__meta', textContent: `${roleName(user.role)} · @${user.username}` }),
            ]),
          ]),
          el('div', { className: 'user-item__actions' }, [
            el('button', {
              className: 'btn btn-ghost btn-sm',
              textContent: '✏️',
              'aria-label': 'Редагувати',
              onClick: () => showUserModal(user, page),
            }),
            el('button', {
              className: 'btn btn-ghost btn-sm text-error',
              textContent: '🗑️',
              'aria-label': 'Видалити',
              onClick: async () => {
                if (!confirm(`Видалити користувача ${user.name}?`)) return;
                try {
                  await api.del(`/api/v1/users/${user.id}`);
                  showToast('Користувача видалено', 'success');
                  loadUsers(listContainer, page);
                } catch (err) {
                  showToast(err.message, 'error');
                }
              },
            }),
          ]),
        ]));
      });
    } catch (err) {
      listContainer.innerHTML = '';
      listContainer.appendChild(el('div', { className: 'empty-state' }, [
        el('div', { className: 'empty-state__icon', textContent: '⚠️' }),
        el('h3', { className: 'empty-state__title', textContent: 'Помилка завантаження' }),
        el('p', { className: 'empty-state__text', textContent: err.message }),
      ]));
    }
  }

  function showUserModal(user, page) {
    const isEdit = !!user;
    const overlay = el('div', {
      className: 'modal-overlay',
      onClick: (e) => { if (e.target === overlay) overlay.remove(); },
    });

    const roles = ['worker', 'mechanic', 'electrician', 'kipiya', 'supervisor', 'admin'];

    const modal = el('div', { className: 'modal' }, [
      el('div', { className: 'modal__header' }, [
        el('h2', { className: 'modal__title', textContent: isEdit ? 'Редагувати' : 'Новий користувач' }),
        el('button', {
          className: 'modal__close',
          textContent: '✕',
          onClick: () => overlay.remove(),
        }),
      ]),
      el('div', { className: 'modal__body' }, [
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: "Ім'я" }),
          el('input', {
            className: 'form-input',
            id: 'modal-name',
            type: 'text',
            placeholder: "Ім'я користувача",
            value: user ? user.name : '',
          }),
        ]),
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Логін' }),
          el('input', {
            className: 'form-input',
            id: 'modal-username',
            type: 'text',
            placeholder: 'login',
            value: user ? user.username : '',
          }),
        ]),
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: isEdit ? 'Новий пароль (або залиште порожнім)' : 'Пароль' }),
          el('input', {
            className: 'form-input',
            id: 'modal-password',
            type: 'password',
            placeholder: isEdit ? '••••••••' : 'Введіть пароль',
          }),
        ]),
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Роль' }),
          (() => {
            const select = el('select', { className: 'form-select', id: 'modal-role' });
            roles.forEach((r) => {
              const opt = el('option', { value: r, textContent: roleName(r) });
              if (user && user.role === r) opt.selected = true;
              select.appendChild(opt);
            });
            return select;
          })(),
        ]),
        el('div', { className: 'form-group' }, [
          el('label', { className: 'form-label', textContent: 'Telegram ID' }),
          el('input', {
            className: 'form-input',
            id: 'modal-telegram',
            type: 'text',
            placeholder: 'Telegram Chat ID',
            value: user && user.telegram_id ? String(user.telegram_id) : '',
          }),
        ]),
      ]),
      el('div', { className: 'modal__footer' }, [
        el('button', {
          className: 'btn btn-ghost',
          textContent: 'Скасувати',
          onClick: () => overlay.remove(),
        }),
        el('button', {
          className: 'btn btn-primary',
          textContent: isEdit ? 'Зберегти' : 'Створити',
          onClick: async (e) => {
            const btn = e.currentTarget;
            const name = $('#modal-name').value.trim();
            const username = $('#modal-username').value.trim();
            const password = $('#modal-password').value;
            const role = $('#modal-role').value;
            const telegramId = $('#modal-telegram').value.trim();

            if (!name || !username) {
              showToast("Заповніть ім'я та логін", 'warning');
              return;
            }

            if (!isEdit && !password) {
              showToast('Введіть пароль', 'warning');
              return;
            }

            btn.disabled = true;
            btn.innerHTML = '<span class="spinner spinner--inline"></span>';

            const body = { name, username, role };
            if (password) body.password = password;
            if (telegramId) body.telegram_id = parseInt(telegramId) || null;

            try {
              if (isEdit) {
                await api.put(`/api/v1/users/${user.id}`, body);
                showToast('Користувача оновлено', 'success');
              } else {
                await api.post('/api/v1/users', body);
                showToast('Користувача створено', 'success');
              }
              overlay.remove();
              const listContainer = $('#user-list', page);
              if (listContainer) loadUsers(listContainer, page);
            } catch (err) {
              showToast(err.message, 'error');
              btn.disabled = false;
              btn.textContent = isEdit ? 'Зберегти' : 'Створити';
            }
          },
        }),
      ]),
    ]);

    overlay.appendChild(modal);
    document.body.appendChild(overlay);

    // Focus first input
    setTimeout(() => {
      const firstInput = $('#modal-name');
      if (firstInput) firstInput.focus();
    }, 100);
  }

  // ============================================================
  // INITIALIZATION
  // ============================================================

  function init() {
    if (!state.user) {
      console.warn('No user data found — redirecting to login');
      return;
    }

    // Render navigation
    renderNav();

    // Register routes
    router.register('/tasks', renderTaskList);
    router.register('/task/{id}', renderTaskDetail);
    router.register('/create', renderCreateTask);
    router.register('/dashboard', renderDashboard);
    router.register('/admin/users', renderAdminUsers);

    // Listen for hash changes
    window.addEventListener('hashchange', () => router.resolve());

    // Handle deep link from server (task ID in URL)
    if (state.taskId) {
      window.location.hash = `#/task/${state.taskId}`;
      return;
    }

    // Initial route
    if (window.location.hash && window.location.hash !== '#' && window.location.hash !== '#/') {
      router.resolve();
    } else {
      router.navigateToDefault();
    }
  }

  // Start app when DOM is ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

})();
