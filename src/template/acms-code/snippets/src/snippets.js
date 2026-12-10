// Why not jQuery: 変数表のポップアップは管理画面の外の素の HTML で、jQuery を読み込まずに済ませるため。
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('textarea').forEach((textarea) => {
    textarea.addEventListener('focus', () => {
      textarea.select();
    });
  });
  document.querySelector('textarea')?.focus();
});
