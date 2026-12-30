set -eu
mkdir -p public/assets/fonts
cp node_modules/bootstrap/dist/css/bootstrap.min.css node_modules/bootstrap-icons/font/bootstrap-icons.min.css node_modules/chart.js/dist/chart.umd.min.js public/assets/
cp node_modules/bootstrap-icons/font/fonts/*.woff* public/assets/fonts/
for pkg in bootstrap bootstrap-icons chart.js; do cp node_modules/$pkg/LICENSE* public/assets/$pkg-license.txt; done
