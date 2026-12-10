/**
 * モジュール ID の編集画面で使う、Google Agent Search のモジュールの宣言。
 *
 * 使う引数がキーワードだけであることを、本体の引数ガイダンス（ACMS.Config.Admin.argGuidance）に登録する。
 * 選択したモジュールに合わせて欄をグレーにするのは本体の処理で、ここでは宣言だけをする。
 */
(() => {
  const argGuidance = window.ACMS?.Config?.Admin?.argGuidance;
  if (!argGuidance) {
    return;
  }
  ['GoogleAgentSearch', 'V2_GoogleAgentSearch'].forEach((name) => {
    argGuidance[name] = ['keyword'];
  });
})();
