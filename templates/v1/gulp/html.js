import GulpFormatHtml from "gulp-format-html";
import GulpPug from "gulp-pug";
import replace from "gulp-replace";

// Сборка html файлов в режиме разработки
export const htmlDev = () => {
	return app.gulp
		.src(app.paths.src.html)
		.pipe(
			GulpPug({
				pretty: true,
			})
		)
		.pipe(
			GulpFormatHtml({
				indent_with_tabs: true,
				preserve_newlines: true
			})
		)
		.pipe(app.gulp.dest(app.paths.build.html))
		.pipe(app.plugins.browserSync.stream());
};

// Сборка html файлов для продакшн
export const htmlProd = () => {
	return app.gulp
		.src(app.paths.src.html)
		.pipe(
			GulpPug({
				pretty: true,
			})
		)
		.pipe(
			GulpFormatHtml({
				indent_with_tabs: true,
				preserve_newlines: true
			})
		)
		.pipe(app.gulp.dest(app.paths.build.html))
		.pipe(replace("img/", app.paths.deploy.imgPath))
		.pipe(app.gulp.dest(app.paths.deploy.pug))
		.pipe(app.plugins.browserSync.stream());
};