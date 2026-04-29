(function () {
    'use strict';

    var imageFields = [
        {
            key: 'field_woomonogram_pos1_image',
            labelId: 'woomonogram-pos1-image-label'
        },
        {
            key: 'field_woomonogram_pos2_image',
            labelId: 'woomonogram-pos2-image-label'
        },
        {
            key: 'field_woomonogram_pos3_image',
            labelId: 'woomonogram-pos3-image-label'
        },
        {
            key: 'field_woomonogram_pos4_image',
            labelId: 'woomonogram-pos4-image-label'
        }
    ];

    function labelImageUploaders() {
        imageFields.forEach(function (fieldConfig) {
            var field = document.querySelector('.acf-field[data-key="' + fieldConfig.key + '"]');
            var label = document.getElementById(fieldConfig.labelId);

            if (!field || !label) {
                return;
            }

            var uploader = field.querySelector('.acf-image-uploader');
            if (!uploader) {
                return;
            }

            uploader.setAttribute('role', 'group');
            uploader.setAttribute('aria-labelledby', fieldConfig.labelId);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', labelImageUploaders);
    } else {
        labelImageUploaders();
    }

    if ('MutationObserver' in window && document.body) {
        var observer = new MutationObserver(labelImageUploaders);
        observer.observe(document.body, {
            childList: true,
            subtree: true
        });
    }
}());
