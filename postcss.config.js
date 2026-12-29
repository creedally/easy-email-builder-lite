module.exports = {
    plugins: {
        'postcss-import': {},
        'postcss-mixins': {},
        'postcss-custom-media': {},
        'postcss-each': {},
        'postcss-nested': {},
        'postcss-preset-env': {
            stage: 2,
            features: {
                'nesting-rules': true,
            },
        },
        'cssnano': {
            autoprefixer: false,
        },
    },
};