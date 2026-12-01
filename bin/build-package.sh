#!/usr/bin/env bash

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BUILD_DIR="${ROOT_DIR}/build"
STAGING_DIR="$(mktemp -d "${TMPDIR:-/tmp}/colibrix-opencart-build.XXXXXX")"
VERSION="${VERSION:-dev}"
ARCHIVE_PATH="${BUILD_DIR}/colibrix_gateway-oc23-${VERSION}.ocmod.zip"

cleanup() {
  rm -rf "${STAGING_DIR}"
}
trap cleanup EXIT

mkdir -p "${STAGING_DIR}/upload"
git -C "${ROOT_DIR}" archive --format=tar HEAD admin catalog system | tar -x -C "${STAGING_DIR}/upload"

REQUIRED_PATHS=(
  "upload/admin/controller/extension/payment/colibrix_gateway.php"
  "upload/admin/language/en-gb/extension/payment/colibrix_gateway.php"
  "upload/catalog/controller/extension/payment/colibrix_gateway.php"
  "upload/catalog/language/en-gb/extension/payment/colibrix_gateway.php"
  "upload/system/library/colibrix_gateway/credentials.php"
  "upload/system/library/colibrix_gateway/catalog_controller.php"
)

for path in "${REQUIRED_PATHS[@]}"; do
  if [[ ! -f "${STAGING_DIR}/${path}" ]]; then
    printf 'Required extension file is missing: %s\n' "${path}" >&2
    exit 1
  fi
done

find "${STAGING_DIR}" -exec touch -t 202001010000.00 {} +

mkdir -p "${BUILD_DIR}"
rm -f "${ARCHIVE_PATH}"
(
  cd "${STAGING_DIR}"
  COPYFILE_DISABLE=1 zip -X -q -r "${ARCHIVE_PATH}" upload
)

printf 'Built %s\n' "${ARCHIVE_PATH}"
