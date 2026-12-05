// Сервер
export const server = (done) => {
  app.plugins.browserSync.init({
    server: "./build/",
    notify: false,
    ui: false,
  });

  done();
};
