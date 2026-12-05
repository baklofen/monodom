import * as nodePath from "path";

// Название папки без лишних символов
const rootFolder = nodePath
  .basename(nodePath.resolve())
  .toLowerCase()
  .replaceAll(/([() ])+/g, "");

// Пути проекта
// Готовые ассеты сразу в сайт MODX (site/ = /var/www/html в контейнере web)
let deployPath = '../../site/assets/templates/v1/';

export const paths = {
  // Файлы проекта
  src: {
    html: "src/templates/*.pug",
    scss: "src/scss/*.scss",
    js: "src/js/*.js",
    img: "src/img/**/*.{png,jpg,jpeg,gif,svg,webp,ico,xml,webmanifest}",
    fonts: "src/fonts/*.{ttf,eot,otf,svg,woff,woff2}",
    svg: "src/svg/*.svg",
    misc: "src/misc/**/*.*",
  },
  // Файлы готовые
  build: {
    html: "build",
    css: "build/css",
    js: "build/js",
    img: "build/img",
    fonts: "build/fonts",
    misc: "build",
    ftp: "build/**/*.*",
  },
  deploy: {
    css: deployPath + "css",
    js: deployPath + "js",
    img: deployPath + "img",
    fonts: deployPath + "fonts",
    pug: deployPath,
    imgPath: '/assets/templates/v1/img/'
  },
  // Отслеживание файлов
  watch: {
    all: "build",
    html: "src/templates/**/*.pug",
    scss: "src/scss/**/*.scss",
    js: "src/js/**/*.js",
    img: "src/img/**/*.{png,jpg,jpeg,gif,svg,webp,ico,xml,webmanifest}",
    fonts: "src/fonts/*.{ttf,eot,otf,svg,woff,woff2}",
    svg: "src/svg/*.svg",
    misc: "src/misc/**/*.*",
  },
  rootFolder: rootFolder,
};
