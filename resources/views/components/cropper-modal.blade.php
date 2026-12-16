<div class="modal fade" id="cropperModal" tabindex="-1" aria-labelledby="cropperModalLabel" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="cropperModalLabel">{{ __('Crop Image') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body position-relative" style="min-height: 500px;">
                <!-- Loading Overlay -->
                <div id="cropperLoadingOverlay" class="position-absolute top-0 start-0 w-100 h-100 bg-white bg-opacity-75 d-flex flex-column justify-content-center align-items-center d-none" style="z-index: 20;">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <div id="cropperLoadingText" class="mt-2 text-primary fw-bold">{{ __('Processing...') }}</div>
                    <button type="button" id="cancelProcessingBtn" class="btn btn-danger btn-sm mt-3">
                        <i class="bi bi-x-circle"></i> {{ __('Cancel') }}
                    </button>
                </div>

                <!-- Refine Editor Overlay -->
                <div id="refineEditorContainer" class="position-absolute top-0 start-0 w-100 h-100 bg-white d-flex flex-column d-none" style="z-index: 15;">
                    <!-- Toolbar -->
                    <div class="p-2 border-bottom bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="d-flex gap-2 align-items-center flex-wrap">
                            <span class="fw-bold text-primary"><i class="bi bi-brush"></i> {{ __('Refine Mask') }}</span>
                            <div class="vr mx-2"></div>

                            <!-- Tools -->
                            <div class="btn-group" role="group" aria-label="Refine Tools">
                                <button type="button" class="btn btn-outline-danger btn-sm active" id="refineToolEraser" title="{{ __('Eraser (Manual)') }}">
                                    <i class="bi bi-eraser-fill"></i> {{ __('Erase') }}
                                </button>
                                <button type="button" class="btn btn-outline-success btn-sm" id="refineToolRestore" title="{{ __('Restore (Manual)') }}">
                                    <i class="bi bi-pencil-fill"></i> {{ __('Restore') }}
                                </button>
                                <button type="button" class="btn btn-outline-primary btn-sm" id="refineToolSmart" title="{{ __('Magic wand: click an area of similar colour to erase it all (W)') }}">
                                    <i class="bi bi-magic"></i> {{ __('Magic Wand') }}
                                </button>
                            </div>

                            {{-- Edge-aware brush + ghost of the un-cut photo (see refineManager) --}}
                            <button type="button" class="btn btn-outline-warning btn-sm text-dark active" id="refineToggleSmartEdge" aria-pressed="true"
                                    title="{{ __('Smart edge: the brush only affects the colour under its centre and stops at edges by itself (S)') }}">
                                <i class="bi bi-bullseye"></i> {{ __('Smart Edge') }}
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm active" id="refineToggleGhost" aria-pressed="true"
                                    title="{{ __('Show the original photo faintly behind, so removed parts can be seen and restored (G)') }}">
                                <i class="bi bi-person-bounding-box"></i> {{ __('Ghost') }}
                            </button>

                            <div class="vr mx-2"></div>

                            <!-- Brush Size -->
                            <div class="d-flex align-items-center gap-2" style="width: 190px;">
                                <i class="bi bi-circle-fill" style="font-size: 0.5rem;"></i>
                                <input type="range" class="form-range" id="refineBrushSize" min="5" max="100" value="20">
                                <i class="bi bi-circle-fill" style="font-size: 1.2rem;"></i>
                                <span class="small text-muted text-nowrap" id="refineBrushSizeLabel" style="min-width:42px;">20px</span>
                            </div>
                        </div>
                        <div class="d-flex gap-2 align-items-center">
                            <!-- Zoom Controls -->
                            <div class="btn-group" role="group">
                                <button type="button" class="btn btn-outline-dark btn-sm" id="refineZoomOut" title="ซูมออก (-)">
                                    <i class="bi bi-dash-lg"></i>
                                </button>
                                <button type="button" class="btn btn-outline-dark btn-sm" id="refineZoomReset" title="รีเซ็ตซูม" style="min-width:50px;">
                                    <span id="refineZoomBtnLabel">100%</span>
                                </button>
                                <button type="button" class="btn btn-outline-dark btn-sm" id="refineZoomIn" title="ซูมเข้า (+)">
                                    <i class="bi bi-plus-lg"></i>
                                </button>
                            </div>
                            <button type="button" class="btn btn-secondary btn-sm" id="refineBtnUndo" disabled>
                                <i class="bi bi-arrow-counterclockwise"></i> {{ __('Undo') }}
                            </button>
                        </div>
                    </div>

                    <div class="px-2 py-1 border-bottom small text-muted bg-white">
                        <i class="bi bi-info-circle"></i>
                        {{ __('Smart Edge: put the centre of the brush on the background — the edge of the brush may overlap the person, it stops at the edge by itself.') }}
                        <span class="text-nowrap">· {{ __('Wheel = zoom · Space / right-drag = move · [ ] = brush size · Ctrl+Z = undo') }}</span>
                    </div>

                    <!-- Canvas Area -->
                    <div class="flex-grow-1 position-relative" id="refineCanvasWrapper" style="cursor: crosshair; overflow: auto; background-image: linear-gradient(45deg, #e0e0e0 25%, transparent 25%), linear-gradient(-45deg, #e0e0e0 25%, transparent 25%), linear-gradient(45deg, transparent 75%, #e0e0e0 75%), linear-gradient(-45deg, transparent 75%, #e0e0e0 75%); background-size: 20px 20px; background-position: 0 0, 0 10px, 10px -10px, -10px 0px;">

                        <canvas id="refineCanvas" style="position: relative; z-index: 1; box-shadow: 0 0 10px rgba(0,0,0,0.1); display: block;"></canvas>

                        <!-- Brush outline that follows the cursor (actual brush size) -->
                        <div id="refineBrushCursor" style="display:none; position:fixed; border:2px solid #dc2626; border-radius:50%; pointer-events:none; z-index:99; box-shadow:0 0 0 1px rgba(255,255,255,0.9);"></div>

                        <!-- Magnifier Circle -->
                        <div id="refineMagnifier" style="display:none; position:fixed; width:150px; height:150px; border-radius:50%; border:3px solid #FF6600; box-shadow:0 0 15px rgba(255,102,0,0.5); overflow:hidden; pointer-events:none; z-index:100;">
                            <canvas id="refineMagnifierCanvas" width="150" height="150" style="width:150px; height:150px;"></canvas>
                        </div>

                        <!-- Zoom Level Indicator -->
                        <div id="refineZoomIndicator" class="position-absolute bottom-0 start-0 m-2 badge bg-dark bg-opacity-75 text-white px-2 py-1" style="z-index:5; font-size:0.75rem;">100%</div>
                    </div>

                    <!-- Footer -->
                    <div class="p-2 border-top bg-white d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-secondary" id="refineBtnCancel">{{ __('Cancel') }}</button>
                        <button type="button" class="btn btn-primary" id="refineBtnSave">{{ __('Apply Changes') }}</button>
                    </div>
                </div>

                <style>
                    .img-container {
                        max-height: 500px;
                        display: block;
                    }
                    .img-container img {
                        max-width: 100%;
                        display: block;
                    }
                </style>
                <div class="img-container" id="cropperContainer">
                    <img id="imageToCrop" src="" alt="Picture" style="display: block; max-width: 100%;">
                </div>

                <!-- Review Container -->
                <div id="cropperReviewContainer" class="d-none text-center py-3 bg-light rounded">
                    <h6 class="text-primary fw-bold mb-3"><i class="bi bi-eye"></i> {{ __('Review Result') }}</h6>
                    <div class="d-flex justify-content-center align-items-center" style="min-height: 200px;">
                        <img id="reviewImage" src="" alt="Review" class="img-fluid border rounded shadow-sm" style="max-height: 400px; max-width: 100%;">
                    </div>
                    <div class="mt-3 text-muted small">
                         <i class="bi bi-info-circle"></i> {{ __('If the face is blurry, try "AI Enhance".') }}
                    </div>
                </div>

                <!-- Rotation / Flip Toolbar -->
                <div class="mt-3 border-top pt-3" id="rotationToolbarContainer">
                    <label class="form-label fw-bold mb-2 text-primary"><i class="bi bi-arrow-repeat"></i> {{ __('หมุน / ปรับองศา') }}</label>
                    <div class="d-flex gap-2 flex-wrap align-items-center">
                        <div class="btn-group" role="group">
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-rotate="-90" title="หมุนซ้าย 90°">
                                <i class="bi bi-arrow-counterclockwise"></i> 90°
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-rotate="90" title="หมุนขวา 90°">
                                <i class="bi bi-arrow-clockwise"></i> 90°
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-flip="x" title="กลับด้าน (Mirror)">
                                <i class="bi bi-symmetry-vertical"></i>
                            </button>
                        </div>
                        <div class="d-flex align-items-center gap-2 flex-grow-1" style="min-width:220px;">
                            <small class="text-muted" style="min-width:60px;">ปรับเอียง</small>
                            <input type="range" class="form-range" id="fineRotationSlider" min="-45" max="45" step="1" value="0" style="max-width:220px;">
                            <span id="fineRotationLabel" class="badge bg-light text-dark" style="min-width:44px;">0°</span>
                            <button type="button" class="btn btn-link btn-sm p-0 text-muted" id="fineRotationReset" title="Reset">
                                <i class="bi bi-x-circle"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Beauty / Adjust Panel -->
                <div class="mt-3 border-top pt-3" id="beautyPanelContainer">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label fw-bold mb-0 text-primary"><i class="bi bi-stars"></i> {{ __('ปรับแสง / แต่งเบื้องต้น') }}</label>
                        <div class="d-flex gap-1">
                            <button type="button" class="btn btn-outline-danger btn-sm" id="undoTransformBtn" title="ย้อนกลับก่อนหน้า 1 ครั้ง" disabled>
                                <i class="bi bi-arrow-90deg-left"></i> ย้อนกลับ
                            </button>
                            <button type="button" class="btn btn-warning btn-sm text-dark" id="autoBeautyBtn">
                                <i class="bi bi-magic"></i> Auto Beauty
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="resetBeautyBtn" title="รีเซ็ตค่า slider ทั้งหมด">
                                <i class="bi bi-arrow-counterclockwise"></i>
                            </button>
                        </div>
                    </div>
                    <div class="row g-2" id="beautySliders">
                        <div class="col-md-6">
                            <label class="form-label small mb-0 d-flex justify-content-between">
                                <span>แสง (Brightness)</span>
                                <span class="text-muted" data-beauty-value="brightness">0</span>
                            </label>
                            <input type="range" class="form-range beauty-slider" data-beauty-key="brightness" min="-50" max="50" step="1" value="0">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small mb-0 d-flex justify-content-between">
                                <span>ความเข้ม (Contrast)</span>
                                <span class="text-muted" data-beauty-value="contrast">0</span>
                            </label>
                            <input type="range" class="form-range beauty-slider" data-beauty-key="contrast" min="-30" max="30" step="1" value="0">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small mb-0 d-flex justify-content-between">
                                <span>สีอิ่มตัว (Saturation)</span>
                                <span class="text-muted" data-beauty-value="saturation">0</span>
                            </label>
                            <input type="range" class="form-range beauty-slider" data-beauty-key="saturation" min="-30" max="30" step="1" value="0">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small mb-0 d-flex justify-content-between">
                                <span>ความอุ่น (Warmth)</span>
                                <span class="text-muted" data-beauty-value="warmth">0</span>
                            </label>
                            <input type="range" class="form-range beauty-slider" data-beauty-key="warmth" min="-30" max="30" step="1" value="0">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small mb-0 d-flex justify-content-between">
                                <span>ความคม (Sharpness)</span>
                                <span class="text-muted" data-beauty-value="sharpness">0</span>
                            </label>
                            <input type="range" class="form-range beauty-slider" data-beauty-key="sharpness" min="0" max="60" step="1" value="0">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small mb-0 d-flex justify-content-between">
                                <span>Smooth ผิว (Skin Smooth)</span>
                                <span class="text-muted" data-beauty-value="skinSmooth">0</span>
                            </label>
                            <input type="range" class="form-range beauty-slider" data-beauty-key="skinSmooth" min="0" max="60" step="1" value="0">
                        </div>
                    </div>
                    <div class="mt-2 d-flex justify-content-end">
                        <button type="button" class="btn btn-success btn-sm" id="applyBeautyBtn">
                            <i class="bi bi-check2-circle"></i> ใช้ค่านี้ / Preview
                        </button>
                    </div>
                    <div class="text-muted small mt-1">
                        <i class="bi bi-info-circle"></i> เลื่อน slider แล้วกด "ใช้ค่านี้" เพื่อประยุกต์ค่าลงบนภาพ
                    </div>
                </div>

                <!-- Background Removal Toolbar -->
                <div class="mt-3 border-top pt-3" id="bgToolbarContainer">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label fw-bold mb-0 text-primary"><i class="bi bi-magic"></i> {{ __('Smart Background Tools') }}</label>
                        <small class="text-muted" style="font-size: 0.8em;">Powered by AI</small>
                    </div>
                    <div class="d-flex gap-2 flex-wrap align-items-center" id="bgToolbar">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bg-action="original">
                            <i class="bi bi-arrow-counterclockwise"></i> {{ __('Original') }}
                        </button>
                        <button type="button" class="btn btn-outline-dark btn-sm" data-bg-action="transparent">
                            <i class="bi bi-grid-3x3"></i> {{ __('Remove BG') }}
                        </button>
                        <button type="button" class="btn btn-outline-dark btn-sm" data-bg-action="white">
                            <i class="bi bi-square-fill text-white border"></i> {{ __('White BG') }}
                        </button>
                        <button type="button" class="btn btn-outline-primary btn-sm" data-bg-action="blue">
                            <i class="bi bi-square-fill" style="color: #65a5ff;"></i> {{ __('Light Blue BG') }}
                        </button>

                        <div class="vr mx-1"></div>

                        <!-- Refine Button -->
                        <button type="button" class="btn btn-warning btn-sm text-dark" id="btnStartRefine">
                            <i class="bi bi-sliders"></i> {{ __('Refine / Edit Mask') }}
                        </button>
                    </div>
                    <div class="text-muted small mt-1">
                        <i class="bi bi-info-circle"></i> {{ __('Select an option to automatically remove and replace the background.') }}
                    </div>
                </div>

                <!-- Auto-Level + Face-Center Crop Toolbar -->
                <div class="mt-3 border-top pt-3" id="autoToolsContainer">
                    <label class="form-label fw-bold mb-2 text-primary"><i class="bi bi-lightning-charge"></i> {{ __('เครื่องมืออัตโนมัติ') }}</label>
                    <div class="d-flex gap-2 flex-wrap align-items-center">
                        <button type="button" class="btn btn-outline-success btn-sm" id="autoLevelBtn" title="ปรับแสงเงาอัตโนมัติ (Histogram Stretch)">
                            🎯 Auto-Level
                        </button>
                        <button type="button" class="btn btn-outline-info btn-sm" id="autoFaceCropBtn" title="{{ __('Frame the photo so the face is centred (finds the face automatically — the first use may take a few seconds)') }}">
                            📐 Auto Face Center Crop
                        </button>
                        <div class="btn-group d-none" id="aiIdPhotoGroup">
                            <button type="button" class="btn btn-outline-primary btn-sm" id="aiIdPhotoBtn" data-body="fill" data-outfit="keep" title="{{ __('The office AI computer straightens the photo, centres the face at the standard ID-photo size and puts a plain background behind — if the body is cut off, AI draws the shoulders. The face is never changed.') }}">
                                🪪 {{ __('AI ID photo layout') }}
                            </button>
                            <button type="button" class="btn btn-outline-primary btn-sm dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                                <span class="visually-hidden">{{ __('More options') }}</span>
                            </button>
                            <ul class="dropdown-menu">
                                <li><button type="button" class="dropdown-item" data-ai-idphoto data-body="fill" data-outfit="keep">🪪 {{ __('Lay out + AI draws the missing body (same clothes)') }}</button></li>
                                <li><button type="button" class="dropdown-item" data-ai-idphoto data-body="fill" data-outfit="shirt">👔 {{ __('Lay out + AI dresses in a white collared shirt') }}</button></li>
                                <li><button type="button" class="dropdown-item" data-ai-idphoto data-body="fill" data-outfit="suit">🤵 {{ __('Lay out + AI dresses in a business suit') }}</button></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><h6 class="dropdown-header">{{ __('Person in the photo (tell AI, no guessing)') }}</h6></li>
                                <li><button type="button" class="dropdown-item active" data-ai-gender="auto">✓ {{ __('From employee data (title/gender)') }}</button></li>
                                <li><button type="button" class="dropdown-item" data-ai-gender="female">{{ __('Woman') }}</button></li>
                                <li><button type="button" class="dropdown-item" data-ai-gender="male">{{ __('Man') }}</button></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><button type="button" class="dropdown-item" data-ai-idphoto data-body="none" data-outfit="keep">📐 {{ __('Lay out only (AI draws nothing)') }}</button></li>
                            </ul>
                        </div>
                        <small class="text-muted ms-2">
                            <i class="bi bi-info-circle"></i> {{ __('Finds the face automatically in every browser') }}
                        </small>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <div id="cropToolbar" class="w-100 d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="button" class="btn btn-primary" id="cropImageBtn">{{ __('Crop & Review') }}</button>
                </div>

                <div id="reviewToolbar" class="d-none w-100 d-flex justify-content-between align-items-center">
                    <button type="button" class="btn btn-outline-secondary" id="backToCropBtn">
                        <i class="bi bi-arrow-left"></i> {{ __('Back') }}
                    </button>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-info text-white shadow-sm" id="enhanceBtn">
                            <i class="bi bi-stars"></i> {{ __('AI Enhance') }}
                        </button>
                        <button type="button" class="btn btn-success shadow-sm" id="confirmSaveBtn">
                            <i class="bi bi-check-lg"></i> {{ __('Use This Image') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

