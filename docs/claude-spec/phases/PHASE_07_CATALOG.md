# Phase 07 — Product and Catalog Management

**Project:** Multi-Tenant Ecommerce SaaS Platform  
**Phase:** 07 of 25  
**Status:** Updated — planned, not implemented  
**Primary stack:** CakePHP 5.x, React.js, Bootstrap, MySQL/MariaDB, AWS S3

## 1. Claude Code operating instructions

Read `MASTER_REQUIREMENTS.md`, `README_CLAUDE_CODE.md` and the completed phase documentation before implementing this phase. Inspect the actual tenant settings, storage configuration and media functionality delivered by earlier phases.

Implement only this phase. Do not start later phases. Before coding, produce an implementation plan covering data model, APIs, upload lifecycle, S3 access strategy, frontend screens, tests, risks and decisions requiring approval. Wait for approval before substantial changes.

## 2. Objective

Build tenant-specific product catalog management, including products, variants, categories, brands, attributes and media.

**All product-related image files must be stored in the approved AWS S3 bucket**, organized under a unique tenant-specific folder/prefix. Product image records and metadata remain in the tenant's ecommerce database; image binaries are stored in S3.

Do not store product image binaries in MySQL/MariaDB.

## 3. Dependencies

- Phase 01 — Ecommerce Foundation.
- Phase 02 — Tenant Resolution.
- Phase 03 — Authentication and Authorization.
- Phase 04 — Tenant Administration and Site Settings, including approved AWS S3 configuration and tenant storage prefix.
- Phase 05–06 — Theme/CMS/media conventions where implemented.

If the approved S3 configuration or storage service is not yet available, define and document the interface/dependency. Do not hard-code credentials or create an insecure temporary upload path.

## 4. Product and catalog functionality

Implement:

- Simple products.
- Variable products.
- Product variants.
- Product attributes and options.
- Product categories and category hierarchy.
- Brands.
- Collections where required by the existing requirements.
- Product title, slug and descriptions.
- SKU and barcode/UPC/GTIN fields where applicable.
- Product status and storefront visibility.
- Weight and dimensions.
- Product specifications.
- Product SEO metadata.
- Related products, cross-sells and upsells.
- Product tax category/classification fields and external provider tax code mapping (tax calculation is Phase 11).
- Search, filtering, sorting and pagination.
- Bulk operations.
- CSV import/export with validation and error reporting.

Variants must support their own SKU, options, media association and inventory/pricing references as required by later phases.

> **CR-03 (decided 2026-12-04, Phase 06 planning, P6-D15 … P6-D17):** the storefront **main menu is the category tree, automatically, at any depth**. Phase 06 builds the menu engine (unlimited depth), the "Product categories" source item, the desktop mega menu and the phone drill-down drawer, plus a `MenuSource` interface. Phase 07 must: give categories a **"show in menu" flag** and a **sort order** within their parent; implement `CategoryMenuSource` (active, visible categories only, in catalog order, links to category pages); add `category` and `product` menu-item link kinds; and clear the menu cache when categories change. See `docs/IMPLEMENTATION/CHANGE_REQUESTS.md` (CR-03).

**Prerequisite for CR-01 (percentage markup, Phase 08):** every product (and variant, where variants are priced separately) must belong to at most one brand and to one or more categories in a hierarchy, and must be able to hold a cost/purchase price, so that Phase 08 can apply markup rules by product, brand or category. See `docs/IMPLEMENTATION/CHANGE_REQUESTS.md` (CR-01).

## 5. AWS S3 product image storage — mandatory

### 5.1 Bucket and tenant folder strategy

Use the bucket and region configured through the tenant's approved Site Settings / platform storage configuration.

> **CR-02 (decided 2026-12-04, Phase 05 Addendum A, P5-D8):** every store uses **its own S3**: bucket, region, folder, CDN and keys (encrypted, write-only), set by the store admin in Settings → Integrations → Media storage. Product and variant images must be stored through `App\Storage\TenantStorageFactory` / `TenantStorage`, under the store's configured folder (default: the store uuid). Uploads are refused with `MEDIA_STORAGE_NOT_CONFIGURED` until media storage is set up. The "platform bucket" wording below is superseded by this.

Recommended key structure:

```text
s3://{approved-bucket}/
    tenants/
        {tenant_uuid}/
            products/
                {product_uuid}/
                    original/
                    optimized/
                    thumbnails/
                {another_product_uuid}/
                    original/
                    optimized/
                    thumbnails/
            product-variants/
                {variant_uuid}/
                    original/
                    optimized/
                    thumbnails/
```

The tenant folder must use a stable, unique, non-guessable tenant identifier (preferably a UUID or platform-issued immutable identifier), not a user-editable store name.

The product/variant folder must use a stable unique product/variant identifier. Do not use a product title as the storage identity.

The precise folder naming can be adapted to existing conventions, but the following are mandatory:

- Every tenant has a unique storage prefix.
- Product and variant assets are organized under that tenant prefix.
- No tenant can list, read, overwrite or delete another tenant's objects.
- Object keys are generated by the backend, not trusted from the browser.
- Store the bucket and object key (or equivalent storage reference) in the tenant database.
- Do not store AWS credentials in image records.

If the platform assigns a separate bucket to a tenant, use the trusted bucket mapping from configuration; retain the same tenant-isolation and key-generation rules.

### 5.2 AWS authentication and permissions

- Prefer GCP-to-AWS workload identity/federation or another short-lived role-based credential mechanism when supported by the deployment.
- If static AWS credentials are unavoidable, obtain them from the approved secret reference mechanism established in Phase 04.
- Never hard-code AWS access keys or secret keys.
- Never expose AWS credentials to React or browser code.
- Never allow the browser to choose an arbitrary bucket, tenant prefix or object key.
- Restrict server-side permissions to the required bucket/prefix and required actions.
- Use private objects by default unless an explicit storefront delivery policy requires public/CDN access.
- For private uploads, use short-lived presigned URLs or server-mediated uploads, with authorization checks.
- Do not make the entire bucket public merely to display product images.
- Use CloudFront or another approved CDN for storefront delivery where configured. Keep the storage origin private where the chosen architecture supports it.

### 5.3 Upload workflow

Implement a secure upload workflow:

1. Authenticate the store administrator.
2. Resolve trusted tenant context.
3. Check permission to manage the target product/variant.
4. Validate file extension, actual MIME/content type, size and image decodability.
5. Reject executable or unsupported content.
6. Generate a unique object key on the server under the tenant's assigned prefix.
7. Upload to the configured S3 bucket using the server-side storage service or a tightly scoped short-lived upload authorization.
8. Verify successful upload and capture object metadata.
9. Create/update the tenant database media record.
10. Return only safe media metadata and a permitted delivery URL/reference.
11. On database failure after upload, clean up the orphaned object or record it for retryable cleanup.
12. On deletion/replacement, apply safe lifecycle rules and remove the object only after confirming it is no longer referenced.

The workflow must handle retries and partial failures without creating duplicate media records or silently losing files.

### 5.4 Image processing

Support an extensible image processing pipeline:

- Preserve original upload where policy requires.
- Generate optimized storefront image variants.
- Generate thumbnails for admin listings.
- Support responsive image sizes.
- Strip sensitive metadata such as EXIF GPS data where appropriate.
- Preserve supported image orientation and color handling.
- Use background jobs for expensive processing if needed.
- Do not block a normal web request with large image transformations.

Do not invent image dimensions or compression settings without defining configurable defaults and testing visual quality.

### 5.5 Media metadata

Create a media library record for each stored asset. Suggested fields:

- id
- product_id (nullable where asset is not yet attached)
- product_variant_id (nullable)
- storage_provider
- bucket_reference
- object_key
- original_filename
- generated_filename
- mime_type
- file_extension
- file_size
- width
- height
- alt_text
- display_order
- is_primary
- processing_status
- upload_status
- created_by
- created
- modified

Use the existing database naming and relationship conventions. Consider a reusable tenant media table rather than duplicating media metadata tables for every entity.

Never store AWS secrets in this table.

### 5.6 Product image management UI

The React product create/edit screen must support:

- Upload one or multiple images.
- Image preview.
- Set primary image.
- Reorder images.
- Edit alt text.
- Remove image.
- Replace image.
- Associate images with product variants where applicable.
- Display upload/processing progress and failures.
- Retry failed uploads.
- Prevent accidental cross-tenant asset selection.

Product listing screens should use optimized thumbnail/delivery URLs, not original full-size files.

### 5.7 Public delivery and URL strategy

Do not assume the S3 bucket's raw URL is always the storefront URL.

Implement a storage URL resolver that can return:
- CloudFront/CDN URL when configured.
- Approved public asset URL where public delivery is explicitly enabled.
- Short-lived signed URL for private assets when required.

Store stable object references in the database. Avoid treating expiring presigned URLs as permanent media identifiers.

Support future CDN/domain changes without rewriting product records.

## 6. Suggested backend architecture

Adapt to existing project conventions:

```text
src/
├── Service/
│   ├── Catalog/
│   │   ├── ProductService.php
│   │   ├── ProductVariantService.php
│   │   └── CatalogImportService.php
│   └── Media/
│       ├── MediaStorageInterface.php
│       ├── S3MediaStorage.php
│       ├── MediaUploadService.php
│       ├── ImageProcessingService.php
│       ├── MediaUrlResolver.php
│       └── TenantStoragePathResolver.php
├── Controller/
│   └── Api/V1/
│       ├── ProductsController.php
│       ├── ProductVariantsController.php
│       ├── CategoriesController.php
│       ├── BrandsController.php
│       └── MediaController.php
```

Use the AWS SDK for PHP only after checking project compatibility and dependency policy.

Keep storage operations behind an interface so that another storage provider can be added later without changing catalog business logic.

## 7. Suggested database entities

Inspect the actual schema first. Suggested entities include:

- products
- product_variants
- product_attributes
- product_attribute_values
- categories
- product_categories
- brands
- product_media (or reusable media_library relationship)
- media_library
- product_related_items
- product_import_jobs
- product_import_errors

Add foreign keys, indexes and unique constraints based on actual relationships. SKU uniqueness must be enforced within the tenant's business rules.

Image binaries belong in S3, not database BLOB columns.

## 8. API requirements

Follow the existing API versioning and authorization conventions. Suggested endpoints:

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/api/v1/products` | List/search products |
| POST | `/api/v1/products` | Create product |
| GET | `/api/v1/products/{id}` | Product detail |
| PUT | `/api/v1/products/{id}` | Update product |
| DELETE | `/api/v1/products/{id}` | Archive/delete according to policy |
| POST | `/api/v1/products/{id}/media` | Upload/attach product image |
| PUT | `/api/v1/products/{id}/media/reorder` | Reorder product images |
| DELETE | `/api/v1/products/{id}/media/{mediaId}` | Remove product image association and safely clean object |
| POST | `/api/v1/products/{id}/variants` | Create variant |
| GET | `/api/v1/categories` | List categories |
| GET | `/api/v1/brands` | List brands |

The exact upload API may use a server-mediated upload or a short-lived, tightly scoped presigned upload flow. The backend must authorize the upload and generate the object key. Do not accept arbitrary bucket/key values from the client.

## 9. Acceptance criteria

### Catalog
- Product, variant, category, brand and attribute workflows work.
- SKU and required field validation work.
- Product search/filter/pagination work.
- CSV import reports invalid rows safely.

### S3 storage
- Uploaded product images are stored in the configured approved S3 bucket.
- Each tenant's files are placed under its unique tenant prefix.
- Product/variant folders use stable unique identifiers.
- Browser cannot choose another tenant's prefix or arbitrary bucket.
- AWS credentials never appear in browser responses or logs.
- Product media metadata is stored in the tenant database.
- Upload, retry, replacement and deletion handle partial failures.
- Public storefront uses the configured CDN/delivery resolver.
- Cross-tenant access tests prove that one tenant cannot access another tenant's assets.
- No image binary is stored in MySQL/MariaDB.

### Quality
- Migrations apply and rollback appropriately.
- Backend and frontend tests pass.
- Frontend production build succeeds.
- Documentation describes bucket policy, IAM permissions, tenant prefix scheme, upload lifecycle and CDN configuration.

## 10. Completion report

Report catalog features, schema, APIs, UI, S3 bucket/prefix design, credential method, IAM/policy requirements, image processing, CDN URL strategy, cross-tenant storage tests and outstanding issues.

Update the phase tracker. Stop and wait for approval before Phase 08.
