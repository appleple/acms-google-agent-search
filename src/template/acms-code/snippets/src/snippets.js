// Why not jQuery: 変数表のポップアップは管理画面の外の素の HTML で、jQuery を読み込まずに済ませるため。
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('textarea').forEach(function (textarea) {
    textarea.addEventListener('focus', function () {
      textarea.select();
    });
  });
  var first = document.querySelector('textarea');
  if (first) {
    first.focus();
  }
});
