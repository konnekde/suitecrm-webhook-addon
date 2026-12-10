# The real browser for the README's screenshots: Playwright's official image (Chromium and its fonts) plus the
# playwright library at the same version, so that the browsers the image holds are the ones the library asks for.
# The script is baked in: the test that runs it copies the add-on zip in and the PNG files out.
FROM mcr.microsoft.com/playwright:v1.65.2-noble
RUN npm install --prefix /opt/screenshots --no-audit --no-fund playwright@1.65.2
COPY screenshots.mjs /opt/screenshots/
WORKDIR /opt/screenshots
CMD ["node", "screenshots.mjs"]
