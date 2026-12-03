(function () {
  const setImage = (box, attachment) => {
    const input = box.querySelector('[data-popup-media-input]');
    const preview = box.querySelector('[data-popup-media-preview]');
    const remove = box.querySelector('[data-popup-media-remove]');
    input.value = attachment ? attachment.id : '';
    preview.innerHTML = '';
    if (attachment) {
      const sizes = attachment.sizes || {};
      const img = document.createElement('img');
      img.src = (sizes.medium || sizes.full || attachment).url;
      img.alt = '';
      preview.appendChild(img);
    }
    remove.hidden = !attachment;
  };

  document.addEventListener('click', (event) => {
    const select = event.target.closest('[data-popup-media-select]');
    if (select) {
      event.preventDefault();
      const box = select.closest('.popup-panels-media');
      const frame = wp.media({
        title: select.dataset.title,
        button: { text: select.dataset.button },
        library: { type: 'image' },
        multiple: false,
      });
      frame.on('select', () => setImage(box, frame.state().get('selection').first().toJSON()));
      frame.open();
      return;
    }

    const remove = event.target.closest('[data-popup-media-remove]');
    if (remove) {
      event.preventDefault();
      setImage(remove.closest('.popup-panels-media'), null);
      return;
    }

    const add = event.target.closest('[data-popup-row-add]');
    if (add) {
      event.preventDefault();
      const rows = document.querySelector('[data-popup-rows]');
      const template = document.querySelector('[data-popup-row-template]');
      const html = template.innerHTML.replace(/__INDEX__/g, String(Date.now()));
      rows.insertAdjacentHTML('beforeend', html);
      return;
    }

    const removeRow = event.target.closest('[data-popup-row-remove]');
    if (removeRow) {
      event.preventDefault();
      removeRow.closest('[data-popup-row]').remove();
    }
  });
}());
