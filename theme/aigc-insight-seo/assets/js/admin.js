(function() {
  function initIconPreview() {
    document.querySelectorAll('.aigc-icon-select').forEach(function(select) {
      select.addEventListener('change', function() {
        var preview = select.parentElement.querySelector('.aigc-icon-preview');
        if (!preview) return;
        var nonce = window.aigcAdmin && aigcAdmin.iconPreviewNonce ? aigcAdmin.iconPreviewNonce : '';
        fetch(ajaxurl + '?action=aigc_icon_preview&icon=' + encodeURIComponent(select.value) + '&_ajax_nonce=' + encodeURIComponent(nonce))
          .then(function(response) { return response.text(); })
          .then(function(svg) { preview.innerHTML = svg; })
          .catch(function() {});
      });
    });
  }


  function initTopicIconUpload() {
    document.querySelectorAll('.aigc-topic-icon-upload').forEach(function(box) {
      var input = box.querySelector('.aigc-topic-icon-id');
      var preview = box.querySelector('.aigc-topic-icon-preview');
      var uploadBtn = box.querySelector('.aigc-topic-icon-upload-btn');
      var removeBtn = box.querySelector('.aigc-topic-icon-remove-btn');
      if (!input || !preview || !uploadBtn || !removeBtn || !window.wp || !wp.media) return;

      var frame;
      uploadBtn.addEventListener('click', function(event) {
        event.preventDefault();
        if (frame) {
          frame.open();
          return;
        }
        frame = wp.media({
          title: '选择百科图标',
          button: { text: '使用此图标' },
          library: { type: 'image' },
          multiple: false
        });
        frame.on('select', function() {
          var attachment = frame.state().get('selection').first().toJSON();
          input.value = attachment.id || '';
          var url = (attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url) || '';
          preview.innerHTML = '';
          if (url) {
            var img = document.createElement('img');
            img.src = url;
            img.alt = '';
            img.className = 'aigc-topic-icon-preview-img';
            preview.appendChild(img);
          } else {
            var selectedText = document.createElement('span');
            selectedText.textContent = '已选择';
            preview.appendChild(selectedText);
          }
          removeBtn.disabled = false;
        });
        frame.open();
      });

      removeBtn.addEventListener('click', function(event) {
        event.preventDefault();
        input.value = '0';
        preview.innerHTML = '<span>未上传</span>';
        removeBtn.disabled = true;
      });
    });
  }

  function initTopicTypeFilter() {
    if (!window.aigcAdmin || !Array.isArray(window.aigcAdmin.topicTypes)) return;
    var params = new URLSearchParams(window.location.search);
    if (params.get('taxonomy') !== 'post_tag') return;
    var actions = document.querySelector('.tablenav.top .alignleft.actions');
    if (!actions || document.getElementById('aigc_topic_type_filter')) return;

    var select = document.createElement('select');
    select.name = 'aigc_topic_type';
    select.id = 'aigc_topic_type_filter';

    var all = document.createElement('option');
    all.value = '';
    all.textContent = '全部百科类型';
    select.appendChild(all);

    window.aigcAdmin.topicTypes.forEach(function(item) {
      var option = document.createElement('option');
      option.value = item.value;
      option.textContent = item.label;
      if (window.aigcAdmin.currentTopicType === item.value) option.selected = true;
      select.appendChild(option);
    });

    actions.insertBefore(select, actions.firstChild);
  }

  document.addEventListener('DOMContentLoaded', function() {
    initIconPreview();
    initTopicIconUpload();
    initTopicTypeFilter();
  });
})();
