/**
 * 通用脚本 - common.js
 */

// AJAX 点赞功能（真实提交到后端）
function initLikeButton() {
  const likeBtn = document.querySelector('.like-btn[data-id]');
  if (!likeBtn) return;
  const countEl = likeBtn.querySelector('span');
  if (!countEl) return;

  let liked = false;

  likeBtn.addEventListener('click', () => {
    if (liked) return; // 只允许点一次
    liked = true;
    likeBtn.classList.add('liked');
    const count = parseInt(countEl.textContent) || 0;
    countEl.textContent = count + 1;

    // 提交到后端
    const fd = new FormData();
    fd.append('action', 'aigc_toggle_like');
    fd.append('_ajax_nonce', aigcAjax.nonce);
    fd.append('id', likeBtn.dataset.id);
    fd.append('type', likeBtn.dataset.type || 'post');
    fetch(aigcAjax.url, { method: 'POST', body: fd }).catch(() => {});
  });
}

// AJAX 阅读量追踪
function initViewTracking(id, type) {
  if (!id) return;
  const fd = new FormData();
  fd.append('action', 'aigc_track_view');
  fd.append('_ajax_nonce', aigcAjax.nonce);
  fd.append('id', id);
  fd.append('type', type || 'post');
  fetch(aigcAjax.url, { method: 'POST', body: fd }).catch(() => {});
}

// 真实分享功能
function initShareButton() {
  const shareBtn = document.getElementById('shareBtn');
  if (!shareBtn) return;

  shareBtn.addEventListener('click', () => {
    const shareData = {
      title: document.title,
      url: window.location.href,
    };

    // 优先使用原生分享 API（移动端）
    if (navigator.share) {
      navigator.share(shareData).catch(() => {});
    } else {
      // 降级：复制链接到剪贴板
      navigator.clipboard.writeText(window.location.href).then(() => {
        const original = shareBtn.querySelector('span');
        if (original) {
          original.textContent = '已复制';
          setTimeout(() => { original.textContent = '分享'; }, 2000);
        }
      }).catch(() => {
        // 兜底：弹出提示
        prompt('复制链接分享：', window.location.href);
      });
    }
  });
}

// 返回顶部
function initBackToTop(btnId) {
  const backToTop = document.getElementById(btnId);
  if (!backToTop) return;

  window.addEventListener('scroll', () => {
    backToTop.classList.toggle('visible', window.scrollY > 500);
  });

  backToTop.addEventListener('click', () => {
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });
}

// 阅读进度条
function initReadingProgress(barId, contentSelector) {
  const progressBar = document.getElementById(barId);
  const content = document.querySelector(contentSelector);
  if (!progressBar || !content) return;

  window.addEventListener('scroll', () => {
    const contentTop = content.offsetTop;
    const contentHeight = content.offsetHeight;
    const scrolled = window.scrollY - contentTop + 200;
    const progress = Math.min(Math.max(scrolled / contentHeight * 100, 0), 100);
    progressBar.style.width = progress + '%';
  });
}

// 目录导航
function initTableOfContents(tocSelector, headingSelector) {
  const tocLinks = document.querySelectorAll(tocSelector);
  const headings = document.querySelectorAll(headingSelector);
  if (!tocLinks.length || !headings.length) return;

  // 点击平滑滚动
  tocLinks.forEach(link => {
    link.addEventListener('click', (e) => {
      e.preventDefault();
      const targetId = link.getAttribute('href').substring(1);
      const target = document.getElementById(targetId);
      if (target) {
        const top = target.getBoundingClientRect().top + window.scrollY - 80;
        window.scrollTo({ top, behavior: 'smooth' });
      }
    });
  });

  // 滚动高亮
  window.addEventListener('scroll', () => {
    let current = '';
    headings.forEach(heading => {
      const top = heading.getBoundingClientRect().top;
      if (top < 120) current = heading.id;
    });
    tocLinks.forEach(link => {
      link.classList.toggle('active', link.getAttribute('href') === '#' + current);
    });
  });
}

// 文章页初始化
function initArticlePage() {
  initLikeButton();
  initShareButton();
  initBackToTop('backToTop');
  initReadingProgress('readingProgress', '.article-content');
  initTableOfContents('.toc-link', '.article-content h2[id]');

  // 追踪阅读量
  const likeBtn = document.querySelector('.like-btn[data-id]');
  if (likeBtn) {
    initViewTracking(likeBtn.dataset.id, likeBtn.dataset.type);
  }
}

// 百科页初始化
function initEncyclopediaPage() {
  initLikeButton();
  initBackToTop('backToTop');
  initReadingProgress('readingProgress', '.topic-content, .list-section');

  // 追踪阅读量
  const likeBtn = document.querySelector('.like-btn[data-id]');
  if (likeBtn) {
    initViewTracking(likeBtn.dataset.id, likeBtn.dataset.type);
  }
}
function initSemanticContent() {
  document.querySelectorAll('.tool-card').forEach(function(card) {
    if (card.classList.contains('tool-card-rendered')) return;

    var name = card.dataset.name || '';
    var url = card.dataset.url || '';
    var desc = card.innerHTML;

    function esc(str) {
      var el = document.createElement('span');
      el.textContent = str;
      return el.innerHTML;
    }

    function isDofollowUrl(linkUrl) {
      try {
        var parsed = new URL(linkUrl, window.location.href);
        var siteHost = window.aigcAjax && aigcAjax.siteHost ? String(aigcAjax.siteHost).toLowerCase() : window.location.hostname.toLowerCase();
        if (parsed.hostname.toLowerCase() === siteHost) return true;
        var domains = window.aigcAjax && Array.isArray(aigcAjax.dofollowDomains) ? aigcAjax.dofollowDomains : [];
        return domains.some(function(domain) {
          domain = String(domain).toLowerCase().trim();
          return domain && (parsed.hostname.toLowerCase() === domain || parsed.hostname.toLowerCase().endsWith('.' + domain));
        });
      } catch (e) {
        return false;
      }
    }

    var html = '<div class="tool-card-header">';
    html += '<h3 class="tool-card-name">' + esc(name) + '</h3>';
    if (url) {
      var rel = isDofollowUrl(url) ? 'noopener' : 'nofollow noopener';
      html += '<a class="tool-card-link" href="' + esc(url) + '" target="_blank" rel="' + rel + '">官网</a>';
    }
    html += '</div>';
    html += '<div class="tool-card-desc">' + desc + '</div>';

    card.innerHTML = html;
    card.classList.add('tool-card-rendered');
  });

  document.querySelectorAll('.key-definition[data-term]').forEach(function(el) {
    var term = el.dataset.term;
    if (term && !el.querySelector('.key-definition-term')) {
      var tag = document.createElement('span');
      tag.className = 'key-definition-term';
      tag.textContent = term;
      el.insertBefore(tag, el.firstChild);
    }
  });
}

document.addEventListener('DOMContentLoaded', function() {
  if (document.querySelector('.article-page')) {
    initArticlePage();
  }
  if (document.querySelector('.topic-page')) {
    initEncyclopediaPage();
  }
  initSemanticContent();
});

