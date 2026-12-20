/**
 * Loads Google Translate only after a visitor presses "Translate".
 */
(function () {
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.gov-translate-button');
    if (!b || window.govTranslateLoaded) {
      return;
    }
    window.govTranslateLoaded = true;
    window.govTranslateInit = function () {
      new google.translate.TranslateElement({pageLanguage: b.dataset.pageLanguage, includedLanguages: b.dataset.languages}, 'gov-translate-widget');
      var n = b.parentNode.querySelector('.gov-translate-note');
      if (n) {
        n.hidden = false;
      }
      b.hidden = true;
    };
    var s = document.createElement('script');
    s.src = 'https://translate.google.com/translate_a/element.js?cb=govTranslateInit';
    document.head.appendChild(s);
  });
})();
